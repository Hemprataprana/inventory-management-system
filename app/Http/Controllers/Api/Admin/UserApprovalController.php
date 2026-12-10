<?php
namespace App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class UserApprovalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $users = User::with('store:id,name,code')
            ->where('role', 'store')
            ->when($request->status, fn($q, $status) => $q->where('status', $status))
            ->latest()
            ->paginate(15);
        return response()->json($users);
    }

    public function approve(Request $request, User $user): JsonResponse
    {
        abort_if($user->role !== 'store', 422, 'Only store users can be approved.');
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
        ]);
        $user->update([
            'status' => 'approved',
            'store_id' => $data['store_id'],
            'rejection_reason' => null,
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
        ]);
        return response()->json([
            'message' => 'User approved.',
            'user' => $user->load('store:id,name,code'),
        ]);
    }
    public function reject(Request $request, User $user): JsonResponse
    {
        abort_if($user->role !== 'store', 422, 'Only store users can be rejected.');
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $user->update([
            'status' => 'rejected',
            'rejection_reason' => $data['reason'],
            'approved_at' => null,
            'approved_by' => null,
        ]);
        return response()->json(['message' => 'User rejected.', 'user' => $user]);
    }
    public function block(User $user): JsonResponse
    {
        abort_if($user->role !== 'store', 422, 'Only store users can be blocked.');
        $user->update(['status' => 'blocked']);
        return response()->json(['message' => 'User blocked.', 'user' => $user]);
    }
    public function unblock(User $user): JsonResponse
    {
        abort_if($user->role !== 'store' || $user->status !== 'blocked', 422, 'This user is not blocked.');
        $user->update(['status' => 'approved']);
        return response()->json(['message' => 'User unblocked.', 'user' => $user]);
    }
}