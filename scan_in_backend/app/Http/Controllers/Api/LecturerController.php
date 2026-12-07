<?php
// Manages Lecturer accounts (Admin & Sub-Admin only).

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class LecturerController extends Controller
{
    public function index(Request $request)
    {
        if (!$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចមើលបញ្ជីគ្រូបង្រៀនបាន។',
            ], 403);
        }

        $lecturersQuery = User::where('role', 'lecturer')
            ->select('id', 'name', 'latin_name', 'email', 'department', 'phone', 'staff_id')
            ->withCount('classes');

        $searchRaw = $request->input('search', $request->input('q'));
        if ($searchRaw !== null && trim((string) $searchRaw) !== '') {
            $searchClean = trim((string) ClassModel::toArabicDigits((string) $searchRaw));
            $likeTerm = '%' . $searchClean . '%';
            $lecturersQuery->where(function ($q) use ($likeTerm) {
                $q->where('name', 'like', $likeTerm)
                    ->orWhere('latin_name', 'like', $likeTerm)
                    ->orWhere('staff_id', 'like', $likeTerm)
                    ->orWhere('email', 'like', $likeTerm)
                    ->orWhere('department', 'like', $likeTerm)
                    ->orWhere('phone', 'like', $likeTerm);
            });
        }

        if ($request->filled('department')) {
            $lecturersQuery->where('department', trim((string) $request->department));
        }

        if ($request->has('per_page') || $request->has('page') || $request->boolean('paginate')) {
            $perPage = (int) $request->input('per_page', 30);
            if ($perPage < 1) {
                $perPage = 30;
            }
            if ($perPage > 100) {
                $perPage = 100;
            }

            $paginator = $lecturersQuery->orderBy('id', 'desc')->paginate($perPage);

            return response()->json([
                'status' => true,
                'data' => $paginator->items(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem() ?? 0,
                    'to' => $paginator->lastItem() ?? 0,
                ],
            ]);
        }

        $lecturers = $lecturersQuery->orderBy('id', 'desc')->get();

        return response()->json(['status' => true, 'data' => $lecturers]);
    }

    public function store(Request $request)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចបង្កើតគណនីគ្រូបង្រៀនបាន។',
            ], 403);
        }

        $this->normalizeLecturerRequest($request);

        $request->validate([
            'name' => 'required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'department' => 'nullable|string|max:255',
            'staff_id' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
        ]);

        $lecturer = User::create([
            'name' => trim($request->name),
            'latin_name' => $request->filled('latin_name') ? trim($request->latin_name) : null,
            'email' => strtolower(trim($request->email)),
            'password' => Hash::make($request->password),
            'must_change_password' => true,
            'role' => 'lecturer',
            'department' => $request->department,
            'staff_id' => $request->staff_id,
            'phone' => $request->phone,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'បានបង្កើតគណនីគ្រូបង្រៀនដោយជោគជ័យ',
            'data' => $lecturer,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចកែប្រែគណនីគ្រូបង្រៀនបាន។',
            ], 403);
        }

        $lecturer = User::where('role', 'lecturer')->find($id);
        if (!$lecturer) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញគណនីគ្រូបង្រៀននេះទេ',
            ], 404);
        }

        $this->normalizeLecturerRequest($request);

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'email' => 'sometimes|required|email|unique:users,email,' . $id,
            'password' => 'nullable|string|min:6',
            'department' => 'nullable|string|max:255',
            'staff_id' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
        ]);

        if ($request->filled('name')) {
            $lecturer->name = trim($request->name);
        }
        if ($request->has('latin_name')) {
            $lecturer->latin_name = $request->filled('latin_name') ? trim($request->latin_name) : null;
        }
        if ($request->filled('email')) {
            $lecturer->email = strtolower(trim($request->email));
        }
        if ($request->filled('password')) {
            $lecturer->password = Hash::make($request->password);
        }
        if ($request->has('department')) {
            $lecturer->department = $request->department;
        }
        if ($request->has('staff_id')) {
            $lecturer->staff_id = $request->staff_id;
        }
        if ($request->has('phone')) {
            $lecturer->phone = $request->phone;
        }

        $lecturer->save();

        return response()->json([
            'status' => true,
            'message' => 'បានកែប្រែគណនីគ្រូបង្រៀនដោយជោគជ័យ',
            'data' => $lecturer,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចលុបគណនីគ្រូបង្រៀនបាន។',
            ], 403);
        }

        $lecturer = User::where('role', 'lecturer')->find($id);
        if (!$lecturer) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញគណនីគ្រូបង្រៀននេះទេ',
            ], 404);
        }

        ClassModel::where('user_id', $id)->update(['user_id' => null]);
        $lecturer->delete();

        return response()->json([
            'status' => true,
            'message' => 'បានលុបគណនីគ្រូបង្រៀនដោយជោគជ័យ',
        ]);
    }

    private function normalizeLecturerRequest(Request $request): void
    {
        $updates = [];
        if ($request->has('email') && $request->email !== null) {
            $updates['email'] = strtolower(trim((string) ClassModel::toArabicDigits((string) $request->email)));
        }
        if ($request->has('staff_id') && $request->staff_id !== null) {
            $cleanStaff = trim((string) ClassModel::toArabicDigits((string) $request->staff_id));
            $updates['staff_id'] = $cleanStaff !== '' ? $cleanStaff : null;
        }
        if ($request->has('phone') && $request->phone !== null) {
            $cleanPhone = trim((string) ClassModel::toArabicDigits((string) $request->phone));
            $updates['phone'] = $cleanPhone !== '' ? $cleanPhone : null;
        }
        if (!empty($updates)) {
            $request->merge($updates);
        }
    }
}
