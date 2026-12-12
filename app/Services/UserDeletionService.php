<?php

namespace App\Services;

use App\Http\Controllers\Auth\AuthController;
use App\Models\AuditLog;
use App\Models\DeletedAccount;
use App\Models\Shipment;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class UserDeletionService
{
    /**
     * Hard-delete a user account and leave a tombstone so login/registration
     * returns the proper deleted-account error. Shipments keep their delivery
     * record with user_id nulled; account-linked PII is scrubbed.
     *
     * @return array{ok:bool,message:string}
     */
    public function delete(User $target, User $actor, ?string $reason = null): array
    {
        if ($target->id === $actor->id) {
            return ['ok' => false, 'message' => 'You cannot delete your own account.'];
        }
        if ($target->isSuperAdmin() && !$actor->isSuperAdmin()) {
            return ['ok' => false, 'message' => 'Only a super administrator can delete a super administrator account.'];
        }

        $email = $target->email;
        $name = $target->name;

        AuthController::revokeUserSessions($target);

        // Passkeys / address book / templates / notifications
        try { $target->webAuthnCredentials()->delete(); } catch (\Throwable) {}
        $target->addresses()->delete();
        $target->templates()->delete();
        $target->notifications()->delete();
        $target->loginActivities()->delete();

        // Documents (vault files)
        foreach ($target->documents()->get() as $doc) {
            if ($doc->path) {
                Storage::disk('local')->delete($doc->path);
            }
            $doc->delete();
        }

        // Shipments: detach account, scrub sender PII tied to the account.
        Shipment::where('user_id', $target->id)->update([
            'user_id' => null,
            'sender_email' => null,
            'sender_phone' => null,
        ]);
        Shipment::where('officer_id', $target->id)->update(['officer_id' => null]);

        // Tickets: anonymize but preserve the support record.
        SupportTicket::where('user_id', $target->id)->update([
            'user_id' => null,
            'email' => 'deleted-account@invalid',
            'name' => 'Deleted account',
        ]);

        AuditLog::record('user_deleted', $actor, [
            'deleted_user_id' => $target->id,
            'email' => $email,
            'reason' => $reason,
        ]);

        $target->delete();

        DeletedAccount::record($email, $name, $reason, $actor->id);

        return ['ok' => true, 'message' => "Account {$email} has been permanently deleted."];
    }
}
