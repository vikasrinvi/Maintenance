<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pm_tools, pm_tool_moves       -> hand tools: how many are needed, owned and given out, and why some are gone
 * pm_purchases, _items, _quotes -> buying anything, with quotations. Replaces pm_purchase_requests (rows are copied)
 * pm_registers, _points, _entries -> daily registers: AC / AHU, CCTV, other machines
 * pm_meetings, _actions         -> minutes of meetings (MOM) for machine purchase and AMC
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_tools', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entity_id')->nullable()->constrained('pm_entities')->nullOnDelete();
            $t->string('name', 120);
            $t->string('size', 60)->nullable();
            $t->string('kind', 40)->default('hand');
            $t->string('place', 80)->nullable();
            $t->unsignedInteger('needed_qty')->default(1);
            $t->unsignedInteger('owned_qty')->default(0);   // kept by ToolService
            $t->unsignedInteger('out_qty')->default(0);     // kept by ToolService
            $t->decimal('unit_cost', 10, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['entity_id', 'is_active']);
        });
        Schema::create('pm_tool_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tool_id')->constrained('pm_tools')->cascadeOnDelete();
            $t->string('type', 20);                          // add | give | return | gone
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('open_qty')->default(0);     // give rows: still with the person
            $t->foreignId('give_id')->nullable()->constrained('pm_tool_moves')->nullOnDelete();
            $t->string('person', 100)->nullable();           // workers often have no login
            $t->foreignId('department_id')->nullable()->constrained('pm_departments')->nullOnDelete();
            $t->date('due_date')->nullable();
            $t->string('reason', 30)->nullable();
            $t->string('note')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['type', 'open_qty']);
            $t->index('created_at');
        });

        Schema::create('pm_purchases', function (Blueprint $t) {
            $t->id();
            $t->string('purchase_no', 30)->unique();
            $t->foreignId('entity_id')->nullable()->constrained('pm_entities')->nullOnDelete();
            $t->string('kind', 20)->default('other');
            $t->string('title', 150);
            $t->text('reason')->nullable();
            $t->date('needed_by')->nullable();
            $t->string('status', 20)->default('asked')->index();
            $t->foreignId('request_id')->nullable()->constrained('pm_requests')->nullOnDelete();
            $t->foreignId('work_order_id')->nullable()->constrained('pm_work_orders')->nullOnDelete();
            $t->foreignId('vendor_id')->nullable()->constrained('pm_vendors')->nullOnDelete();
            $t->decimal('amount', 14, 2)->nullable();
            $t->string('decision_note')->nullable();
            $t->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('order_no', 60)->nullable();
            $t->date('order_date')->nullable();
            $t->date('expected_date')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamps();
        });
        Schema::create('pm_purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('pm_purchases')->cascadeOnDelete();
            $t->foreignId('tool_id')->nullable()->constrained('pm_tools')->nullOnDelete();
            $t->foreignId('spare_id')->nullable()->constrained('pm_spares')->nullOnDelete();
            $t->string('name', 150);
            $t->decimal('quantity', 12, 2);
            $t->string('unit', 20)->nullable();
            $t->decimal('received_qty', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('pm_purchase_quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('pm_purchases')->cascadeOnDelete();
            $t->foreignId('vendor_id')->constrained('pm_vendors');
            $t->decimal('amount', 14, 2);                    // full amount to pay, tax included
            $t->unsignedInteger('delivery_days')->nullable();
            $t->string('warranty', 80)->nullable();
            $t->string('note')->nullable();
            $t->boolean('is_chosen')->default(false);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('pm_registers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 80);
            $t->string('point_name', 40)->default('Machine'); // what one line is called: AC, Camera, ...
            $t->string('icon', 40)->default('bi-journal-check');
            $t->string('subject_type', 30)->default('other');  // kind of request made from a problem
            $t->json('fields')->nullable();                    // [{key,label,unit}]
            $t->boolean('per_shift')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('pm_register_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('register_id')->constrained('pm_registers')->cascadeOnDelete();
            $t->foreignId('entity_id')->nullable()->constrained('pm_entities')->nullOnDelete();
            $t->foreignId('asset_id')->nullable()->constrained('pm_assets')->nullOnDelete();
            $t->string('name', 100);
            $t->string('place', 100)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('pm_register_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('point_id')->constrained('pm_register_points')->cascadeOnDelete();
            $t->date('entry_date');
            $t->unsignedBigInteger('shift_id')->default(0);    // 0 = once a day
            $t->string('status', 10);                          // ok | off | problem
            $t->json('readings')->nullable();
            $t->string('note')->nullable();
            $t->foreignId('request_id')->nullable()->constrained('pm_requests')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['point_id', 'entry_date', 'shift_id']);
            $t->index(['entry_date', 'status']);
        });

        Schema::create('pm_meetings', function (Blueprint $t) {
            $t->id();
            $t->string('meeting_no', 30)->unique();
            $t->foreignId('entity_id')->nullable()->constrained('pm_entities')->nullOnDelete();
            $t->string('kind', 20)->default('other');           // machine | amc | other
            $t->string('title', 150);
            $t->dateTime('held_at');
            $t->string('place', 100)->nullable();
            $t->text('people');
            $t->text('discussion')->nullable();
            $t->text('decision')->nullable();
            $t->foreignId('purchase_id')->nullable()->constrained('pm_purchases')->nullOnDelete();
            $t->foreignId('amc_id')->nullable()->constrained('pm_amc_contracts')->nullOnDelete();
            $t->foreignId('vendor_id')->nullable()->constrained('pm_vendors')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('pm_meeting_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('meeting_id')->constrained('pm_meetings')->cascadeOnDelete();
            $t->string('task');
            $t->string('person', 100)->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('users', fn (Blueprint $t) => $t->string('language', 5)->nullable()->after('email'));

        $this->copyOldPurchaseRequests();

        foreach ([
            ['ac', 'AC / AHU / ECU', 'AC', 'bi-snow', 'electrical', true, [['key' => 'temp', 'label' => 'Temperature', 'unit' => '°C'], ['key' => 'humidity', 'label' => 'Humidity', 'unit' => '%']]],
            ['cctv', 'CCTV cameras', 'Camera', 'bi-camera-video', 'it', false, [['key' => 'days', 'label' => 'Recording kept', 'unit' => 'days']]],
            ['machines', 'Other daily machines', 'Machine', 'bi-fan', 'electrical', true, [['key' => 'hours', 'label' => 'Hours run', 'unit' => 'h'], ['key' => 'pressure', 'label' => 'Pressure', 'unit' => '']]],
        ] as [$code, $name, $point, $icon, $subject, $shift, $fields]) {
            DB::table('pm_registers')->insert(['code' => $code, 'name' => $name, 'point_name' => $point, 'icon' => $icon, 'subject_type' => $subject, 'per_shift' => $shift, 'fields' => json_encode($fields), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** The old requisitions stay in their table; the app works with the copies from now on. */
    protected function copyOldPurchaseRequests(): void
    {
        $status = ['pending' => 'asked', 'approved' => 'approved', 'ordered' => 'ordered', 'received' => 'received', 'cancelled' => 'rejected'];
        foreach (DB::table('pm_purchase_requests as p')->join('pm_spares as s', 's.id', '=', 'p.spare_id')->orderBy('p.id')->select('p.*', 's.name as spare_name', 's.uom')->get() as $old) {
            $id = DB::table('pm_purchases')->insertGetId([
                'purchase_no' => $old->pr_no, 'kind' => 'spare', 'title' => $old->spare_name, 'reason' => $old->remarks, 'needed_by' => $old->required_by_date, 'status' => $status[$old->status] ?? 'asked',
                'entity_id' => $old->work_order_id ? DB::table('pm_work_orders')->where('id', $old->work_order_id)->value('entity_id') : null,
                'request_id' => $old->request_id, 'work_order_id' => $old->work_order_id, 'vendor_id' => $old->vendor_id, 'asked_by' => $old->requested_by,
                'received_at' => $old->status === 'received' ? $old->updated_at : null, 'created_at' => $old->created_at, 'updated_at' => $old->updated_at,
            ]);
            DB::table('pm_purchase_items')->insert(['purchase_id' => $id, 'spare_id' => $old->spare_id, 'name' => $old->spare_name, 'quantity' => $old->required_qty, 'unit' => $old->uom,
                'received_qty' => $old->status === 'received' ? $old->required_qty : 0, 'created_at' => $old->created_at, 'updated_at' => $old->updated_at]);
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('language'));
        foreach (['pm_meeting_actions', 'pm_meetings', 'pm_register_entries', 'pm_register_points', 'pm_registers', 'pm_purchase_quotes', 'pm_purchase_items', 'pm_purchases', 'pm_tool_moves', 'pm_tools'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
