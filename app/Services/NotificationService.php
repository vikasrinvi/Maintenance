<?php

namespace App\Services;

use App\Mail\AlertMail;
use App\Models\MaintenanceRequest;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * In-app notifications.
 *
 * notifyUser()        -> one person
 * notifyPermission()  -> everyone whose role has that permission (e.g. all inspectors)
 *
 * $dedupeKey makes repeated scheduler runs safe: the same key never creates a second row.
 */
class NotificationService
{
    public static function notifyUser(?int $userId, string $type, string $title, ?string $message = null, ?string $link = null, string $level = 'info', ?string $dedupeKey = null): void
    {
        if (!$userId) {
            return;
        }
        $key = $dedupeKey ? $dedupeKey . ':' . $userId : null;

        if ($key && Notification::where('dedupe_key', $key)->exists()) {
            return;
        }

        $notification = Notification::create([
            'user_id'    => $userId,
            'type'       => $type,
            'title'      => $title,
            'message'    => $message,
            'link'       => $link,
            'level'      => $level,
            'dedupe_key' => $key,
        ]);
        self::sendEmail($notification);
    }

    /**
     * Same alert by email, when it is switched on in Settings. Mails go through the queue and only
     * after the database transaction is saved, and a mail problem never stops the actual work.
     */
    protected static function sendEmail(Notification $notification): void
    {
        if (setting('pm.email_alerts', '0') !== '1') {
            return;
        }
        $user = User::find($notification->user_id);
        if (!$user?->is_active || !$user->email) {
            return;
        }
        DB::afterCommit(function () use ($user, $notification) {
            try {
                Mail::to($user->email)->queue(new AlertMail($notification->title, (string) $notification->message, $notification->link));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** Tell the approvers whose limit covers the amount. If nobody's does, tell all approvers. */
    public static function notifyApprovers(MaintenanceRequest $request, string $title, string $message): void
    {
        $approvers = self::usersWithPermission('pm.requests.approve', $request->entity_id);
        $able = $approvers->filter(fn ($u) => $u->canApproveAmount($request->estimated_cost));
        self::notifyUsers($able->isNotEmpty() ? $able : $approvers, 'approval_pending', $title, $message, route('requests.show', $request), 'warning');
    }

    public static function notifyUsers(Collection|array $users, string $type, string $title, ?string $message = null, ?string $link = null, string $level = 'info', ?string $dedupeKey = null): void
    {
        foreach ($users as $user) {
            $id = $user instanceof User ? $user->id : (int) $user;
            self::notifyUser($id, $type, $title, $message, $link, $level, $dedupeKey);
        }
    }

    /** Notify every active user who holds the given permission through any role. */
    public static function notifyPermission(string $permission, string $type, string $title, ?string $message = null, ?string $link = null, string $level = 'info', ?string $dedupeKey = null, ?int $entityId = null): void
    {
        $users = self::usersWithPermission($permission, $entityId);
        self::notifyUsers($users, $type, $title, $message, $link, $level, $dedupeKey);
    }

    /** Only people who may see the company the record belongs to. */
    public static function usersWithPermission(string $permission, ?int $entityId = null): Collection
    {
        $roleIds = Role::whereHas('permissions', fn ($q) => $q->where('name', $permission))
            ->orWhere('slug', 'super-admin')
            ->pluck('id');

        return User::where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('pm_roles.id', $roleIds))
            ->with(['roles', 'entities'])->get()->filter(fn ($u) => $u->mayUseEntity($entityId))->values();
    }

    public static function markAllRead(int $userId): void
    {
        Notification::where('user_id', $userId)->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);
    }
}
