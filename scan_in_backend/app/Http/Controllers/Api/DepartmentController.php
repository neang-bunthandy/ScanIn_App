<?php
// Returns preset and custom departments used by students and classes.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Models\User;

class DepartmentController extends Controller
{
    public function index()
    {
        $preset = [
            'ព័ត៌មានវិទ្យា (IT)',
            'វិទ្យាសាស្ត្រកុំព្យូទ័រ (CS)',
            'វិស្វកម្មសូហ្វវែរ (SE)',
            'គ្រប់គ្រងពាណិជ្ជកម្ម (BBA)',
            'គណនេយ្យ និងហិរញ្ញវត្ថុ (Accounting)',
            'ភាសាអង់គ្លេស (English)',
            'វិស្វកម្មសំណង់ស៊ីវិល (Civil Engineering)',
            'ទូទៅ (General)',
        ];

        $fromUsers = User::where('role', '!=', 'sub_admin')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department')
            ->toArray();

        $fromClasses = ClassModel::whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department')
            ->toArray();

        $all = [];
        foreach (array_merge($preset, $fromUsers, $fromClasses) as $dept) {
            $clean = trim((string)$dept);
            $lower = strtolower($clean);
            if ($clean === '' || str_contains($clean, 'ការិយាល័យសិក្សា') || str_contains($lower, 'academic affairs')) {
                continue;
            }
            if (!in_array($clean, $all)) {
                $all[] = $clean;
            }
        }

        return response()->json([
            'status' => true,
            'data' => $all,
        ]);
    }
}
