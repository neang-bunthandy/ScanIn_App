<?php
// Manages Sub-Admin accounts (Master Admin only).

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class SubAdminController extends Controller
{
    public function index(Request $request)
    {
        if (!$request->user()->isMasterAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែ Master Admin ប៉ុណ្ណោះដែលអាចមើលបញ្ជី Sub-Admin បាន។',
            ], 403);
        }

        $subAdmins = User::where('role', 'sub_admin')
            ->select('id', 'name', 'latin_name', 'email', 'department', 'phone', 'status', 'created_at')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json(['status' => true, 'data' => $subAdmins]);
    }

    public function store(Request $request)
    {
        if (!$request->user()->isMasterAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែ Master Admin ប៉ុណ្ណោះដែលអាចបង្កើត Sub-Admin បាន។',
            ], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'department' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
        ]);

        $subAdmin = User::create([
            'name' => trim($request->name),
            'latin_name' => $request->filled('latin_name') ? trim($request->latin_name) : null,
            'email' => strtolower(trim($request->email)),
            'password' => Hash::make($request->password),
            'role' => 'sub_admin',
            'department' => $request->department,
            'phone' => $request->phone,
            'status' => 'active',
        ]);

        return response()->json([
            'status' => true,
            'message' => 'បានបង្កើតគណនី Sub-Admin ដោយជោគជ័យ',
            'data' => $subAdmin,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        if (!$request->user()->isMasterAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែ Master Admin ប៉ុណ្ណោះដែលអាចកែប្រែ Sub-Admin បាន។',
            ], 403);
        }

        $subAdmin = User::where('role', 'sub_admin')->find($id);
        if (!$subAdmin) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញគណនី Sub-Admin នេះទេ',
            ], 404);
        }

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'email' => 'sometimes|required|email|unique:users,email,' . $id,
            'password' => 'nullable|string|min:6',
            'department' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'status' => 'nullable|in:active,inactive',
        ]);

        if ($request->filled('name')) {
            $subAdmin->name = trim($request->name);
        }
        if ($request->has('latin_name')) {
            $subAdmin->latin_name = $request->filled('latin_name') ? trim($request->latin_name) : null;
        }
        if ($request->filled('email')) {
            $subAdmin->email = strtolower(trim($request->email));
        }
        if ($request->filled('password')) {
            $subAdmin->password = Hash::make($request->password);
        }
        if ($request->has('department')) {
            $subAdmin->department = $request->department;
        }
        if ($request->has('phone')) {
            $subAdmin->phone = $request->phone;
        }
        if ($request->filled('status')) {
            $subAdmin->status = strtolower(trim($request->status));
        }

        $subAdmin->save();

        return response()->json([
            'status' => true,
            'message' => 'បានកែប្រែគណនី Sub-Admin ដោយជោគជ័យ',
            'data' => $subAdmin,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        if (!$request->user()->isMasterAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែ Master Admin ប៉ុណ្ណោះដែលអាចលុប Sub-Admin បាន។',
            ], 403);
        }

        if ((int)$request->user()->id === (int)$id) {
            return response()->json([
                'status' => false,
                'message' => 'មិនអាចលុបគណនី Master Admin ផ្ទាល់ខ្លួនបានឡើយ។',
            ], 400);
        }

        $targetUser = User::find($id);
        if (!$targetUser) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញគណនីនេះទេ',
            ], 404);
        }

        if ($targetUser->role === 'admin') {
            return response()->json([
                'status' => false,
                'message' => 'មិនអាចលុបគណនី Master Admin បានដាច់ខាត។',
            ], 403);
        }

        if ($targetUser->role !== 'sub_admin') {
            return response()->json([
                'status' => false,
                'message' => 'គណនីនេះមិនមែនជា Sub-Admin ឡើយ។',
            ], 400);
        }

        $targetUser->delete();

        return response()->json([
            'status' => true,
            'message' => 'បានលុបគណនី Sub-Admin ដោយជោគជ័យ',
        ]);
    }
}
