<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\PurchaseQuote;
use App\Models\Spare;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Buying: ask, compare quotations, approve, order, receive. Received tools and spares go into stock by themselves. */
class PurchaseService
{
    public function __construct(protected StockLedgerService $stock, protected ToolService $tools)
    {
    }

    /** @param array $items [['name' =>, 'quantity' =>, 'unit' =>, 'tool_id' =>, 'spare_id' =>], ...] */
    public function ask(array $data, array $items): Purchase
    {
        return DB::transaction(function () use ($data, $items) {
            $purchase = Purchase::create($data + ['purchase_no' => DocumentNumberService::next('purchase'), 'asked_by' => auth()->id()]);
            foreach ($items as $item) {
                $purchase->items()->create($item);
            }
            $purchase->logHistory('created', $data['reason'] ?? null, null, 'asked');
            NotificationService::notifyPermission('pm.purchase.manage', 'purchase_new', 'To buy: ' . $purchase->title, $purchase->reason, route('purchases.show', $purchase), 'info', null, $purchase->entity_id);
            return $purchase;
        });
    }

    /** One spare part, from the store or a work order. */
    public function askForSpare(Spare $spare, float $quantity, array $data = []): Purchase
    {
        return $this->ask($data + ['kind' => 'spare', 'title' => $spare->name], [['spare_id' => $spare->id, 'name' => $spare->name, 'quantity' => $quantity, 'unit' => $spare->uom]]);
    }

    public function addQuote(Purchase $purchase, array $data, ?array $files): PurchaseQuote
    {
        $this->mustBe($purchase, ['asked', 'quotes']);
        return DB::transaction(function () use ($purchase, $data, $files) {
            $quote = $purchase->quotes()->create($data + ['user_id' => auth()->id()]);
            AttachmentService::storeMany($quote, $files, 'quotation');
            $from = $purchase->status;
            $purchase->update(['status' => 'quotes']);
            $purchase->logHistory('quote_added', $quote->vendor->name . ': ' . money($quote->amount), $from, 'quotes');
            NotificationService::notifyUsers($this->approvers($purchase), 'purchase_quote', 'Quotation for ' . $purchase->title, $quote->vendor->name . ', ' . money($quote->amount), route('purchases.show', $purchase), 'warning', 'purchase-quote-' . $quote->id);
            return $quote;
        });
    }

    public function removeQuote(PurchaseQuote $quote): void
    {
        $purchase = $quote->purchase;
        $this->mustBe($purchase, ['quotes']);
        DB::transaction(function () use ($quote, $purchase) {
            foreach ($quote->attachments as $file) {
                AttachmentService::delete($file);
            }
            $purchase->logHistory('quote_removed', $quote->vendor->name . ': ' . money($quote->amount));
            $quote->delete();
            if (!$purchase->quotes()->exists()) {
                $purchase->update(['status' => 'asked']);
            }
        });
    }

    /** With a quotation, or for small things with just a supplier and an amount. */
    public function approve(Purchase $purchase, ?PurchaseQuote $quote, ?int $vendorId, ?float $amount, ?string $note): void
    {
        $this->mustBe($purchase, ['asked', 'quotes']);
        $user = auth()->user();
        $amount = $quote ? (float) $quote->amount : $amount;

        if (setting('pm.block_self_approval', '1') === '1' && $purchase->asked_by === $user->id && !$user->isSuperAdmin()) {
            throw ValidationException::withMessages(['approve' => 'You asked for this yourself, so somebody else has to approve it.']);
        }
        $limit = $user->approvalLimit('pm.purchase.approve');
        if (!$user->isSuperAdmin() && $limit !== null && $amount > $limit) {
            throw ValidationException::withMessages(['approve' => 'You can approve up to ' . money($limit) . '. This one is ' . money($amount) . '.']);
        }
        if ($quote && !$note && $quote->amount > $purchase->quotes()->min('amount')) {
            throw ValidationException::withMessages(['decision_note' => 'This is not the lowest price. Please write why you choose it.']);
        }

        DB::transaction(function () use ($purchase, $quote, $vendorId, $amount, $note, $user) {
            $from = $purchase->status;
            $purchase->quotes()->update(['is_chosen' => false]);
            $quote?->update(['is_chosen' => true]);
            $purchase->update(['status' => 'approved', 'vendor_id' => $quote?->vendor_id ?? $vendorId, 'amount' => $amount, 'decision_note' => $note, 'approved_by' => $user->id, 'approved_at' => now()]);
            $purchase->logHistory('approved', trim(($quote ? $quote->vendor->name . ', ' : '') . money($amount) . '. ' . $note), $from, 'approved');
            NotificationService::notifyUser($purchase->asked_by, 'purchase_approved', 'Approved: ' . $purchase->title, null, route('purchases.show', $purchase), 'success');
            NotificationService::notifyPermission('pm.purchase.manage', 'purchase_approved', 'Place the order: ' . $purchase->title, null, route('purchases.show', $purchase), 'info', 'purchase-order-' . $purchase->id, $purchase->entity_id);
        });
    }

    public function reject(Purchase $purchase, string $note): void
    {
        $this->mustBe($purchase, ['asked', 'quotes', 'approved']);
        $from = $purchase->status;
        $purchase->update(['status' => 'rejected', 'decision_note' => $note]);
        $purchase->logHistory('rejected', $note, $from, 'rejected');
        NotificationService::notifyUser($purchase->asked_by, 'purchase_rejected', 'Not approved: ' . $purchase->title, $note, route('purchases.show', $purchase), 'danger');
    }

    public function order(Purchase $purchase, array $data): void
    {
        $this->mustBe($purchase, ['approved']);
        $purchase->update($data + ['status' => 'ordered', 'order_date' => today()]);
        $purchase->update(['order_no' => $purchase->order_no ?: 'PO-' . substr($purchase->purchase_no, 3)]);
        $purchase->logHistory('ordered', 'Order ' . $purchase->order_no, 'approved', 'ordered');
    }

    /** @param array<int,float> $quantities item id => received now */
    public function receive(Purchase $purchase, array $quantities, ?array $files): void
    {
        $this->mustBe($purchase, ['approved', 'ordered']);
        DB::transaction(function () use ($purchase, $quantities, $files) {
            $purchase = Purchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $this->mustBe($purchase, ['approved', 'ordered']);
            $items = $purchase->items()->lockForUpdate()->with(['tool', 'spare'])->get();
            // The price is only known per piece when one kind of thing was bought
            $each = $purchase->amount && $items->count() === 1 && $items[0]->quantity > 0 ? round($purchase->amount / $items[0]->quantity, 2) : null;
            $got = [];

            foreach ($items as $item) {
                $now = (float) ($quantities[$item->id] ?? 0);
                if ($now <= 0) {
                    continue;
                }
                if ($now > $item->left) {
                    throw ValidationException::withMessages(["received.{$item->id}" => "{$item->name}: only " . ($item->left + 0) . ' left to receive.']);
                }
                if ($item->tool) {
                    if (floor($now) != $now) {
                        throw ValidationException::withMessages(["received.{$item->id}" => "{$item->name}: please enter a whole number."]);
                    }
                    $this->tools->add($item->tool, (int) $now, 'Bought, ' . $purchase->purchase_no);
                    if ($each) {
                        $item->tool->update(['unit_cost' => $each]);
                    }
                } elseif ($item->spare) {
                    $this->stock->record(['spare_id' => $item->spare_id, 'type' => 'receipt', 'quantity' => $now, 'unit_cost' => $each ?? $item->spare->unit_cost, 'transaction_date' => today()->toDateString(),
                        'reference_no' => $purchase->purchase_no, 'remarks' => 'Received against ' . $purchase->purchase_no]);
                }
                $item->increment('received_qty', $now);
                $got[] = ($now + 0) . ' ' . $item->name;
            }
            if (!$got) {
                throw ValidationException::withMessages(['received' => 'Please enter how many came.']);
            }
            AttachmentService::storeMany($purchase, $files, 'bill');
            $all = $purchase->items()->get()->every(fn ($i) => $i->left <= 0);
            $from = $purchase->status;
            if ($all) {
                $purchase->update(['status' => 'received', 'received_at' => now()]);
                NotificationService::notifyUser($purchase->asked_by, 'purchase_received', 'Received: ' . $purchase->title, null, route('purchases.show', $purchase), 'success');
            }
            $purchase->logHistory('received', implode(', ', $got), $from, $all ? 'received' : $from);
        });
    }

    /** Picks the chosen supplier, or makes a new one from a name and phone number typed in the same form. */
    public static function vendorFrom(array $data): ?int
    {
        if (!empty($data['vendor_id'])) {
            return (int) $data['vendor_id'];
        }
        $name = trim((string) ($data['new_vendor'] ?? ''));
        if ($name === '') {
            return null;
        }
        $vendor = Vendor::where('name', $name)->first() ?? Vendor::create(['code' => self::vendorCode(), 'name' => $name, 'phone' => $data['new_vendor_phone'] ?? null, 'is_active' => true]);
        return $vendor->id;
    }

    public static function vendorCode(): string
    {
        $n = (int) Vendor::max('id') + 1;
        while (Vendor::where('code', $code = sprintf('SUP-%03d', $n))->exists()) {
            $n++;
        }
        return $code;
    }

    protected function approvers(Purchase $purchase)
    {
        return NotificationService::usersWithPermission('pm.purchase.approve', $purchase->entity_id)->reject(fn (User $u) => $u->id === auth()->id());
    }

    protected function mustBe(Purchase $purchase, array $statuses): void
    {
        if (!in_array($purchase->status, $statuses)) {
            throw ValidationException::withMessages(['status' => 'This is already "' . (Purchase::STATUSES[$purchase->status] ?? $purchase->status) . '". Please open the page again.']);
        }
    }
}
