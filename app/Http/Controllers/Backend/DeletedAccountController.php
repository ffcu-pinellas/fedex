<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DeletedAccount;
use App\Services\UserDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DeletedAccountController extends Controller
{
    public function index()
    {
        return view('admin.deleted-accounts.index', [
            'accounts' => DeletedAccount::latest('deleted_at')->paginate(20),
        ]);
    }

    public function restore(Request $request, DeletedAccount $deletedAccount)
    {
        $data = $request->validate([
            'temporary_password' => ['required', 'string', AuthController::passwordRule()],
        ]);
        $user = $deletedAccount->restoreAccount($data['temporary_password']);
        AuditLog::record('deleted_account.restored', $user, ['email' => $user->email]);
        return back()->with('success', 'Account restored for ' . $user->email . ' with the temporary password you set. Share it securely through a separate channel.');
    }

    public function purge(DeletedAccount $deletedAccount)
    {
        AuditLog::record('deleted_account.purged', null, ['email' => $deletedAccount->email]);
        $deletedAccount->delete();
        return back()->with('success', 'Tombstone purged — this email can register again as a new account.');
    }
}
