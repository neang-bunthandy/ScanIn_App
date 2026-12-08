// Students management, Excel/CSV import, and device reset screen.
import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/gestures.dart';
import 'package:flutter/services.dart';
import 'package:archive/archive.dart';
import 'package:excel/excel.dart' hide Border;
import '../core/app_colors.dart';
import '../core/app_language.dart';
import '../core/app_routes.dart';
import '../models/user_model.dart';
import '../services/auth_service.dart';
import '../services/class_service.dart';
import '../utils/web_export_helper.dart';
import '../widgets/admin_search_field.dart';
import '../widgets/editable_combo_field.dart';
import 'admin_scaffold.dart';

class AdminStudentsScreen extends StatefulWidget {
  const AdminStudentsScreen({super.key});

  @override
  State<AdminStudentsScreen> createState() => _AdminStudentsScreenState();
}

class _AdminStudentsScreenState extends State<AdminStudentsScreen> {
  final ScrollController _horizontalScrollCtrl = ScrollController();
  List<Map<String, dynamic>> _students = [];
  UserModel? _currentUser;
  bool _isLoading = true;
  String? _filterGeneration;
  String? _filterIntakeYear;
  int? _filterYearLevel;
  String? _filterShift;
  String? _filterDepartment;
  String? _filterStatus;
  final TextEditingController _searchCtrl = TextEditingController();
  String? _searchQuery;
  Timer? _searchDebounce;

  int _currentPage = 1;
  int _perPage = 30;
  int _lastPage = 1;
  int _totalCount = 0;
  int _fromItem = 0;
  int _toItem = 0;
  int _maleCount = 0;
  int _femaleCount = 0;
  bool _isPageLoading = false;
  List<String> _availableGenerations = [];
  List<String> _availableIntakeYears = [];

  @override
  void dispose() {
    _searchDebounce?.cancel();
    _horizontalScrollCtrl.dispose();
    _searchCtrl.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _currentUser = AuthService.cachedUser;
    ClassService.fetchDepartments().then((_) {
      if (mounted) setState(() {});
    });
    _initData();
  }

  Future<void> _initData() async {
    setState(() => _isLoading = true);
    final user = await AuthService.getCurrentUser();
    if (mounted) {
      setState(() => _currentUser = user);
    }
    await _loadStudents(page: 1);
    if (mounted) {
      setState(() => _isLoading = false);
    }
  }

  Future<void> _loadStudents({int? page}) async {
    final targetPage = page ?? _currentPage;
    if (mounted) {
      setState(() => _isPageLoading = true);
    }
    final res = await ClassService.getStudentsPaginated(
      page: targetPage,
      perPage: _perPage,
      search: _searchQuery,
      generation: _filterGeneration,
      intakeYear: _filterIntakeYear,
      yearLevel: _filterYearLevel,
      shift: _filterShift,
      department: _filterDepartment,
      status: _filterStatus,
    );
    if (!mounted) return;
    if (res != null) {
      final list = List<Map<String, dynamic>>.from(res['data'] as List? ?? []);
      final meta = Map<String, dynamic>.from(res['meta'] as Map? ?? {});
      final filters = Map<String, dynamic>.from(res['filters'] as Map? ?? {});
      setState(() {
        _students = list;
        _currentPage = (meta['current_page'] as num?)?.toInt() ?? targetPage;
        _lastPage = (meta['last_page'] as num?)?.toInt() ?? 1;
        _totalCount = (meta['total'] as num?)?.toInt() ?? list.length;
        _fromItem = (meta['from'] as num?)?.toInt() ?? 0;
        _toItem = (meta['to'] as num?)?.toInt() ?? 0;
        _maleCount = (meta['male_count'] as num?)?.toInt() ?? 0;
        _femaleCount = (meta['female_count'] as num?)?.toInt() ?? 0;
        _availableGenerations = List<String>.from(filters['generations'] as List? ?? []);
        _availableIntakeYears = List<String>.from(filters['intake_years'] as List? ?? []);
        _isPageLoading = false;
      });
    } else {
      setState(() => _isPageLoading = false);
    }
  }

  Future<void> _openCreateStudentDialog() async {
    final nameCtrl = TextEditingController();
    final latinNameCtrl = TextEditingController();
    final emailCtrl = TextEditingController();
    final passwordCtrl = TextEditingController(text: 'password123');
    final codeCtrl = TextEditingController(text: 'STU00${_students.length + 1}');
    final deptCtrl = TextEditingController(text: ClassService.presetDepartments.first);
    final deptOptions = ClassService.buildDepartmentOptions(
      _students.map((s) => (s['department'] ?? '').toString()),
    );
    final genOptions = ClassService.buildGenerationOptions(
      _students.map((s) => (s['generation'] ?? '').toString()),
    );
    final intakeOptions = ClassService.buildIntakeYearOptions(
      _students.map((s) => (s['intake_year'] ?? '').toString()),
    );
    final generationCtrl = TextEditingController(text: genOptions.length > 2 ? genOptions[2] : genOptions.first);
    final intakeYearCtrl = TextEditingController(text: '${DateTime.now().year}');
    int selectedYearLevel = ClassService.suggestYearLevelFromIntake(intakeYearCtrl.text);
    String selectedShift = 'weekday_morning';
    String selectedStatus = 'active';
    final phoneCtrl = TextEditingController(text: '098 765 432');
    String selectedGender = 'ប្រុស (Male)';
    final dobCtrl = TextEditingController(text: '2004-01-01');

    final created = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setDlgState) {
            final isDark = Theme.of(context).brightness == Brightness.dark;
            final textCol = isDark ? Colors.white : AppColors.textPrimary;

            return AlertDialog(
          backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: AppColors.primary.withValues(alpha: 0.15),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: const Icon(Icons.school_rounded, color: AppColors.primary, size: 24),
              ),
              const SizedBox(width: 12),
              Text(
                AppLanguage.tr('បង្កើតគណនីសិស្សថ្មី', 'Create New Student Account'),
                style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold, color: textCol),
              ),
            ],
          ),
          content: SizedBox(
            width: 480,
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    AppLanguage.tr(
                      'សាលាជាអ្នកបង្កើតគណនី (Email/Password) ឱ្យសិស្សយកទៅ Login លើ Mobile App៖',
                      'School admin creates student accounts for mobile login:',
                    ),
                    style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                  ),
                  const SizedBox(height: 16),

                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: nameCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ឈ្មោះជាអក្សរខ្មែរ *', 'Khmer Name *'),
                            hintText: 'បញ្ចូលឈ្មោះ',
                            prefixIcon: const Icon(Icons.person_outline_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextField(
                          controller: latinNameCtrl,
                          onChanged: (val) {
                            if (emailCtrl.text.isEmpty || emailCtrl.text.endsWith('@scanin.app')) {
                              if (val.trim().isNotEmpty) {
                                emailCtrl.text = '${val.trim().toLowerCase().replaceAll(' ', '.')}@scanin.app';
                              } else {
                                emailCtrl.text = '';
                              }
                            }
                          },
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ឈ្មោះជាអក្សរឡាតាំង', 'Latin Name'),
                            hintText: 'e.g. Sokha Meng',
                            prefixIcon: const Icon(Icons.translate_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),

                  Row(
                    children: [
                      SizedBox(
                        width: 160,
                        child: TextField(
                          controller: codeCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('អត្តលេខសិស្ស', 'Student ID'),
                            hintText: 'STU001',
                            prefixIcon: const Icon(Icons.badge_outlined, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: EditableComboField(
                          controller: deptCtrl,
                          labelText: AppLanguage.tr('ដេប៉ាតឺម៉ង់ / មហាវិទ្យាល័យ', 'Department'),
                          hintText: 'ឧ. ព័ត៌មានវិទ្យា (IT) ឬវាយថ្មី',
                          suggestions: deptOptions,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),

                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: emailCtrl,
                          keyboardType: TextInputType.emailAddress,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('អ៊ីមែល (Email)', 'Email Address'),
                            hintText: 'student@scanin.app',
                            prefixIcon: const Icon(Icons.email_outlined, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextField(
                          controller: passwordCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ពាក្យសម្ងាត់ (Password)', 'Initial Password'),
                            prefixIcon: const Icon(Icons.lock_outline_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),

                  Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: selectedGender,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ភេទ (Gender)', 'Gender'),
                            prefixIcon: const Icon(Icons.wc_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                          items: const [
                            DropdownMenuItem(value: 'ប្រុស (Male)', child: Text('ប្រុស (Male)')),
                            DropdownMenuItem(value: 'ស្រី (Female)', child: Text('ស្រី (Female)')),
                          ],
                          onChanged: (val) {
                            if (val != null) selectedGender = val;
                          },
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextField(
                          controller: dobCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ថ្ងៃកំណើត (YYYY-MM-DD)', 'Date of Birth'),
                            hintText: '2004-01-01',
                            prefixIcon: const Icon(Icons.calendar_today_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),

                  TextField(
                    controller: phoneCtrl,
                    decoration: InputDecoration(
                      labelText: AppLanguage.tr('លេខទូរស័ព្ទ (Phone Number)', 'Phone Number'),
                      prefixIcon: const Icon(Icons.phone_outlined, size: 20),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                    ),
                  ),
                  const SizedBox(height: 14),

                  Row(
                    children: [
                      Expanded(
                        flex: 3,
                        child: EditableComboField(
                          controller: generationCtrl,
                          labelText: AppLanguage.tr('ជំនាន់ (Generation)', 'Generation'),
                          hintText: 'ឧ. ជំនាន់ទី 16 (Gen 16)',
                          suggestions: genOptions,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        flex: 2,
                        child: EditableComboField(
                          controller: intakeYearCtrl,
                          labelText: AppLanguage.tr('ចាប់ពីឆ្នាំ', 'Start Year'),
                          hintText: 'ឧ. 2026',
                          keyboardType: TextInputType.number,
                          suggestions: intakeOptions,
                          onChanged: (val) {
                            final cleanVal = ClassService.toArabicDigits(val).trim();
                            if (cleanVal.length == 4 && int.tryParse(cleanVal) != null) {
                              setDlgState(() {
                                selectedYearLevel = ClassService.suggestYearLevelFromIntake(cleanVal);
                              });
                            }
                          },
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<int>(
                          key: ValueKey('create-yl-$selectedYearLevel'),
                          isExpanded: true,
                          initialValue: selectedYearLevel,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ឆ្នាំសិក្សាបច្ចុប្បន្ន (Year Level)', 'Current Year Level'),
                            prefixIcon: const Icon(Icons.stairs_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                          ),
                          items: ClassService.yearLevels
                              .map((y) => DropdownMenuItem<int>(
                                    value: y,
                                    child: Text(ClassService.yearLevelLabel(y), overflow: TextOverflow.ellipsis),
                                  ))
                              .toList(),
                          onChanged: (val) {
                            if (val != null) setDlgState(() => selectedYearLevel = val);
                          },
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          isExpanded: true,
                          initialValue: selectedStatus,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ស្ថានភាព (Status)', 'Status'),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                          ),
                          items: ClassService.presetStatuses
                              .map((s) => DropdownMenuItem<String>(
                                    value: s,
                                    child: Text(ClassService.studentStatusLabel(s), overflow: TextOverflow.ellipsis),
                                  ))
                              .toList(),
                          onChanged: (val) {
                            if (val != null) setDlgState(() => selectedStatus = val);
                          },
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  DropdownButtonFormField<String>(
                    isExpanded: true,
                    initialValue: selectedShift,
                    decoration: InputDecoration(
                      labelText: AppLanguage.tr('វេនសិក្សា (Study Shift)', 'Study Shift'),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                    ),
                    items: ClassService.presetShifts
                        .map((sh) => DropdownMenuItem<String>(
                              value: sh,
                              child: Text(ClassService.shiftLabel(sh), overflow: TextOverflow.ellipsis),
                            ))
                        .toList(),
                    onChanged: (val) {
                      if (val != null) setDlgState(() => selectedShift = val);
                    },
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: Text(AppLanguage.tr('បោះបង់', 'Cancel')),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.primary,
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              onPressed: () async {
                if (nameCtrl.text.trim().isEmpty || emailCtrl.text.trim().isEmpty || passwordCtrl.text.isEmpty || codeCtrl.text.trim().isEmpty) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(
                      content: Text(AppLanguage.tr(
                        'សូមបញ្ចូលឈ្មោះ អត្តលេខ អ៊ីមែល និងពាក្យសម្ងាត់ឱ្យបានត្រឹមត្រូវ!',
                        'Please fill in Name, Student ID, Email and Password!',
                      )),
                      backgroundColor: AppColors.error,
                    ),
                  );
                  return;
                }

                final deptVal = deptCtrl.text.trim().isNotEmpty
                    ? deptCtrl.text.trim()
                    : ClassService.presetDepartments.first;
                ClassService.registerCustomDepartment(deptVal);

                final result = await ClassService.createStudent(
                  name: nameCtrl.text.trim(),
                  latinName: latinNameCtrl.text.trim().isNotEmpty ? latinNameCtrl.text.trim() : null,
                  email: emailCtrl.text.trim(),
                  password: passwordCtrl.text,
                  studentCode: codeCtrl.text.trim(),
                  gender: selectedGender.contains('ស្រី') ? 'ស្រី' : 'ប្រុស',
                  dateOfBirth: dobCtrl.text.trim(),
                  department: deptVal,
                  generation: generationCtrl.text.trim(),
                  intakeYear: intakeYearCtrl.text.trim(),
                  yearLevel: selectedYearLevel,
                  shift: selectedShift,
                  status: selectedStatus,
                  phone: phoneCtrl.text.trim(),
                );

                if (ctx.mounted) {
                  if (result['success'] == true) {
                    Navigator.pop(ctx, true);
                  } else {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        content: Text(result['message'] as String),
                        backgroundColor: AppColors.error,
                      ),
                    );
                  }
                }
              },
              child: Text(AppLanguage.tr('បង្កើតគណនីសិស្ស', 'Create Account')),
            ),
          ],
        );
          },
        );
      },
    );

    if (created == true) {
      await _loadStudents();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(AppLanguage.tr(
              'បានបង្កើតគណនីសិស្សចូល Database ដោយជោគជ័យ!',
              'Student account created in database successfully!',
            )),
            backgroundColor: AppColors.success,
          ),
        );
      }
    }
  }

  Future<void> _openEditStudentDialog(Map<String, dynamic> stu) async {
    final id = stu['id'] as int;
    final nameCtrl = TextEditingController(text: stu['name'] ?? '');
    final latinNameCtrl = TextEditingController(text: stu['latin_name'] ?? '');
    final emailCtrl = TextEditingController(text: stu['email'] ?? '');
    final passwordCtrl = TextEditingController();
    final codeCtrl = TextEditingController(text: stu['student_code'] ?? '');
    final existingDept = (stu['department'] ?? '').toString().trim();
    final deptOptions = ClassService.buildDepartmentOptions(
      _students.map((s) => (s['department'] ?? '').toString()),
    );
    final deptCtrl = TextEditingController(
      text: existingDept.isNotEmpty ? existingDept : ClassService.presetDepartments.first,
    );
    final genOptions = ClassService.buildGenerationOptions(
      _students.map((s) => (s['generation'] ?? '').toString()),
    );
    final intakeOptions = ClassService.buildIntakeYearOptions(
      _students.map((s) => (s['intake_year'] ?? '').toString()),
    );
    final existingGen = (stu['generation'] ?? '').toString().trim();
    final existingIntake = (stu['intake_year'] ?? '').toString().trim();
    final generationCtrl = TextEditingController(
      text: existingGen.isNotEmpty ? existingGen : (genOptions.length > 2 ? genOptions[2] : genOptions.first),
    );
    final intakeYearCtrl = TextEditingController(
      text: existingIntake.isNotEmpty ? existingIntake : '${DateTime.now().year}',
    );
    final existingYear = stu['year_level'] is int
        ? stu['year_level'] as int
        : int.tryParse(stu['year_level']?.toString() ?? '');
    int selectedYearLevel = (existingYear != null && existingYear >= 1 && existingYear <= 5)
        ? existingYear
        : ClassService.suggestYearLevelFromIntake(intakeYearCtrl.text);
    final rawStatus = (stu['status'] ?? 'active').toString().toLowerCase();
    String selectedStatus = ClassService.presetStatuses.contains(rawStatus) ? rawStatus : 'active';
    String? selectedShift = ClassService.normalizeShift(stu['shift']?.toString());
    final phoneCtrl = TextEditingController(text: stu['phone'] ?? '');
    String selectedGender = (stu['gender'] != null && stu['gender'].toString().contains('ស្រី')) ? 'ស្រី (Female)' : 'ប្រុស (Male)';
    final dobCtrl = TextEditingController(text: stu['date_of_birth'] ?? '');

    final updated = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setDlgState) {
            final isDark = Theme.of(context).brightness == Brightness.dark;
            final textCol = isDark ? Colors.white : AppColors.textPrimary;

            return AlertDialog(
          backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: AppColors.primary.withValues(alpha: 0.15),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: const Icon(Icons.edit_note_rounded, color: AppColors.primary, size: 24),
              ),
              const SizedBox(width: 12),
              Text(
                AppLanguage.tr('កែសម្រួលគណនីសិស្ស', 'Edit Student Account'),
                style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold, color: textCol),
              ),
            ],
          ),
          content: SizedBox(
            width: 480,
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    AppLanguage.tr(
                      'កែសម្រួលព័ត៌មានសិស្ស (ទុកប្រអប់ Password ទទេ ប្រសិនបើមិនចង់ប្តូរ Password ថ្មី)៖',
                      'Edit student info (Leave password empty to keep current password):',
                    ),
                    style: const TextStyle(fontSize: 12, color: AppColors.textSecondary),
                  ),
                  const SizedBox(height: 16),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: nameCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ឈ្មោះជាអក្សរខ្មែរ *', 'Khmer Name *'),
                            hintText: 'ឧ. សុខា ម៉េង',
                            prefixIcon: const Icon(Icons.person_outline_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextField(
                          controller: latinNameCtrl,
                          onChanged: (val) {
                            if (emailCtrl.text.isEmpty || emailCtrl.text.endsWith('@scanin.app')) {
                              if (val.trim().isNotEmpty) {
                                emailCtrl.text = '${val.trim().toLowerCase().replaceAll(' ', '.')}@scanin.app';
                              } else {
                                emailCtrl.text = '';
                              }
                            }
                          },
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ឈ្មោះជាអក្សរឡាតាំង', 'Latin Name'),
                            hintText: 'e.g. Sokha Meng',
                            prefixIcon: const Icon(Icons.translate_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: codeCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('អត្តលេខសិស្ស (Student ID)', 'Student ID'),
                            prefixIcon: const Icon(Icons.badge_outlined, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextField(
                          controller: phoneCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('លេខទូរស័ព្ទ (Phone)', 'Phone Number'),
                            prefixIcon: const Icon(Icons.phone_outlined, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: emailCtrl,
                          keyboardType: TextInputType.emailAddress,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('អ៊ីមែល (Email)', 'Email Address'),
                            prefixIcon: const Icon(Icons.email_outlined, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextField(
                          controller: passwordCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ពាក្យសម្ងាត់ថ្មី (Password)', 'New Password (Optional)'),
                            hintText: AppLanguage.tr('(មិនប្តូរទុកទទេ)', '(Keep current)'),
                            prefixIcon: const Icon(Icons.lock_outline_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),

                  Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          initialValue: selectedGender,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ភេទ (Gender)', 'Gender'),
                            prefixIcon: const Icon(Icons.wc_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                          items: const [
                            DropdownMenuItem(value: 'ប្រុស (Male)', child: Text('ប្រុស (Male)')),
                            DropdownMenuItem(value: 'ស្រី (Female)', child: Text('ស្រី (Female)')),
                          ],
                          onChanged: (val) {
                            if (val != null) selectedGender = val;
                          },
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: TextField(
                          controller: dobCtrl,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ថ្ងៃកំណើត (YYYY-MM-DD)', 'Date of Birth'),
                            hintText: '2004-01-01',
                            prefixIcon: const Icon(Icons.calendar_today_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  EditableComboField(
                    controller: deptCtrl,
                    labelText: AppLanguage.tr('ដេប៉ាតឺម៉ង់ / មហាវិទ្យាល័យ', 'Department / Faculty'),
                    hintText: 'ឧ. ព័ត៌មានវិទ្យា (IT) ឬវាយឈ្មោះថ្មី',
                    prefixIcon: Icons.account_balance_outlined,
                    suggestions: deptOptions,
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        flex: 3,
                        child: EditableComboField(
                          controller: generationCtrl,
                          labelText: AppLanguage.tr('ជំនាន់ (Generation)', 'Generation'),
                          hintText: 'ឧ. ជំនាន់ទី 16 (Gen 16)',
                          suggestions: genOptions,
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        flex: 2,
                        child: EditableComboField(
                          controller: intakeYearCtrl,
                          labelText: AppLanguage.tr('ចាប់ពីឆ្នាំ', 'Start Year'),
                          hintText: 'ឧ. 2026',
                          keyboardType: TextInputType.number,
                          suggestions: intakeOptions,
                          onChanged: (val) {
                            final cleanVal = ClassService.toArabicDigits(val).trim();
                            if (cleanVal.length == 4 && int.tryParse(cleanVal) != null) {
                              setDlgState(() {
                                selectedYearLevel = ClassService.suggestYearLevelFromIntake(cleanVal);
                              });
                            }
                          },
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Row(
                    children: [
                      Expanded(
                        child: DropdownButtonFormField<int>(
                          key: ValueKey('edit-yl-$selectedYearLevel'),
                          isExpanded: true,
                          initialValue: selectedYearLevel,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ឆ្នាំសិក្សាបច្ចុប្បន្ន (Year Level)', 'Current Year Level'),
                            prefixIcon: const Icon(Icons.stairs_rounded, size: 20),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                          ),
                          items: ClassService.yearLevels
                              .map((y) => DropdownMenuItem<int>(
                                    value: y,
                                    child: Text(ClassService.yearLevelLabel(y), overflow: TextOverflow.ellipsis),
                                  ))
                              .toList(),
                          onChanged: (val) {
                            if (val != null) setDlgState(() => selectedYearLevel = val);
                          },
                        ),
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: DropdownButtonFormField<String>(
                          isExpanded: true,
                          initialValue: selectedStatus,
                          decoration: InputDecoration(
                            labelText: AppLanguage.tr('ស្ថានភាព (Status)', 'Status'),
                            border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                            contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                          ),
                          items: ClassService.presetStatuses
                              .map((s) => DropdownMenuItem<String>(
                                    value: s,
                                    child: Text(ClassService.studentStatusLabel(s), overflow: TextOverflow.ellipsis),
                                  ))
                              .toList(),
                          onChanged: (val) {
                            if (val != null) setDlgState(() => selectedStatus = val);
                          },
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  DropdownButtonFormField<String?>(
                    isExpanded: true,
                    initialValue: selectedShift,
                    decoration: InputDecoration(
                      labelText: AppLanguage.tr('វេនសិក្សា (Study Shift)', 'Study Shift'),
                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                    ),
                    items: [
                      DropdownMenuItem<String?>(
                        value: null,
                        child: Text(AppLanguage.tr('មិនទាន់កំណត់វេន', 'Not specified')),
                      ),
                      ...ClassService.presetShifts.map(
                        (sh) => DropdownMenuItem<String?>(
                          value: sh,
                          child: Text(ClassService.shiftLabel(sh), overflow: TextOverflow.ellipsis),
                        ),
                      ),
                    ],
                    onChanged: (val) {
                      setDlgState(() => selectedShift = val);
                    },
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: Text(AppLanguage.tr('បោះបង់', 'Cancel')),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.primary,
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              onPressed: () async {
                if (nameCtrl.text.trim().isEmpty || emailCtrl.text.trim().isEmpty || codeCtrl.text.trim().isEmpty) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(
                      content: Text(AppLanguage.tr(
                        'សូមបញ្ចូលឈ្មោះ អត្តលេខ និងអ៊ីមែលឱ្យបានត្រឹមត្រូវ!',
                        'Please fill in Name, Student ID and Email!',
                      )),
                      backgroundColor: AppColors.error,
                    ),
                  );
                  return;
                }

                final deptVal = deptCtrl.text.trim().isNotEmpty
                    ? deptCtrl.text.trim()
                    : ClassService.presetDepartments.first;
                ClassService.registerCustomDepartment(deptVal);

                final result = await ClassService.updateStudent(
                  id: id,
                  name: nameCtrl.text.trim(),
                  latinName: latinNameCtrl.text.trim().isNotEmpty ? latinNameCtrl.text.trim() : null,
                  email: emailCtrl.text.trim(),
                  studentCode: codeCtrl.text.trim(),
                  gender: selectedGender.contains('ស្រី') ? 'ស្រី' : 'ប្រុស',
                  dateOfBirth: dobCtrl.text.trim(),
                  password: passwordCtrl.text.isNotEmpty ? passwordCtrl.text : null,
                  department: deptVal,
                  generation: generationCtrl.text.trim(),
                  intakeYear: intakeYearCtrl.text.trim(),
                  yearLevel: selectedYearLevel,
                  shift: selectedShift ?? '',
                  status: selectedStatus,
                  phone: phoneCtrl.text.trim(),
                );

                if (ctx.mounted) {
                  if (result['success'] == true) {
                    Navigator.pop(ctx, true);
                  } else {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(
                        content: Text(result['message'] as String),
                        backgroundColor: AppColors.error,
                      ),
                    );
                  }
                }
              },
              child: Text(AppLanguage.tr('រក្សាទុកការកែប្រែ', 'Save Changes')),
            ),
          ],
        );
          },
        );
      },
    );

    if (updated == true) {
      await _loadStudents();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(AppLanguage.tr(
              'បានកែប្រែគណនីសិស្សបានជោគជ័យ!',
              'Student account updated successfully!',
            )),
            backgroundColor: AppColors.success,
          ),
        );
      }
    }
  }

  Future<void> _openImportStudentsDialog() async {
    final csvTextCtrl = TextEditingController();
    List<Map<String, dynamic>> parsedStudents = [];
    List<String> duplicateWarnings = [];
    String? selectedFileName;

    final batchGenCtrl = TextEditingController(text: 'ជំនាន់ទី 16 (Gen 16)');
    final batchIntakeCtrl = TextEditingController(text: '2024');
    int batchYearLevel = 2;
    String batchShift = 'weekday_morning';
    final batchDeptCtrl = TextEditingController(text: ClassService.presetDepartments.first);
    final deptOptions = ClassService.buildDepartmentOptions(
      _students.map((s) => (s['department'] ?? '').toString()),
    );

    final genOptions = ClassService.buildGenerationOptions(
      _students.map((s) => (s['generation'] ?? '').toString()),
    );
    final intakeOptions = ClassService.buildIntakeYearOptions(
      _students.map((s) => (s['intake_year'] ?? '').toString()),
    );

    String generateStudentEmail(String latinName, String code) {
      if (latinName.trim().isNotEmpty) {
        String name = latinName.trim().toLowerCase();
        String emailName = name.replaceAll(' ', '.');
        return '$emailName@scanin.app';
      }
      String cleanCode = code.trim().toLowerCase().replaceAll('-', '');
      return '$cleanCode@scanin.app';
    }

    String normKey(String v) => v.trim().toLowerCase().replaceAll(RegExp(r'\s+'), ' ');

    void processRows(List<List<String>> allRows, void Function(void Function()) setDlgState) {
      final list = <Map<String, dynamic>>[];
      final warnings = <String>[];

      if (allRows.isEmpty) {
        setDlgState(() {
          parsedStudents = [];
          duplicateWarnings = [];
        });
        return;
      }

      int startIndex = 0;
      final firstLineLower = allRows.first.join(',').toLowerCase();
      if (firstLineLower.contains('name') ||
          firstLineLower.contains('code') ||
          firstLineLower.contains('id') ||
          firstLineLower.contains('ឈ្មោះ')) {
        startIndex = 1;
      }

      final existingCodes = _students
          .map((s) => normKey(ClassService.toArabicDigits((s['student_code'] ?? '').toString())))
          .where((v) => v.isNotEmpty)
          .toSet();
      final existingEmails = _students
          .map((s) => normKey(ClassService.toArabicDigits((s['email'] ?? '').toString())))
          .where((v) => v.isNotEmpty)
          .toSet();
      final existingNames = _students
          .map((s) => normKey((s['name'] ?? '').toString()))
          .where((v) => v.isNotEmpty)
          .toSet();

      final seenCodes = <String>{};
      final seenEmails = <String>{};
      final seenNames = <String>{};

      for (int i = startIndex; i < allRows.length; i++) {
        final parts = allRows[i].map((p) => p.trim()).toList();
        if (parts.length < 2) continue;

        final code = ClassService.toArabicDigits(parts[0]).trim().toUpperCase();
        final name = parts[1];
        if (code.isEmpty || name.isEmpty) continue;

        String latinName = '';
        String gender = 'ប្រុស';
        String dob = '';
        String email = '';
        String dept = batchDeptCtrl.text.trim().isNotEmpty
            ? batchDeptCtrl.text.trim()
            : ClassService.presetDepartments.first;
        String gen = ClassService.normalizeGeneration(batchGenCtrl.text);
        String intake = ClassService.toArabicDigits(batchIntakeCtrl.text).trim();
        int yearLevel = batchYearLevel;
        String shift = batchShift;
        String phone = '';

        if (parts.length >= 10) {
          latinName = parts.length > 2 ? parts[2] : '';
          gender = parts.length > 3 && parts[3].isNotEmpty ? parts[3] : 'ប្រុស';
          dob = parts.length > 4 ? ClassService.toArabicDigits(parts[4]).trim() : '';
          email = parts.length > 5 ? ClassService.toArabicDigits(parts[5]).trim().toLowerCase() : '';
          dept = parts.length > 6 && parts[6].isNotEmpty
              ? parts[6]
              : (batchDeptCtrl.text.trim().isNotEmpty ? batchDeptCtrl.text.trim() : ClassService.presetDepartments.first);
          if (parts.length > 7 && parts[7].isNotEmpty) {
            gen = ClassService.normalizeGeneration(parts[7]);
          }
          if (parts.length > 8 && parts[8].isNotEmpty) {
            intake = ClassService.toArabicDigits(parts[8]).trim();
          }
          if (parts.length > 9 && parts[9].isNotEmpty) {
            final ylClean = ClassService.toArabicDigits(parts[9]).trim();
            final ylMatch = RegExp(r'(\d+)').firstMatch(ylClean);
            if (ylMatch != null) {
              yearLevel = int.parse(ylMatch.group(1)!);
            }
          }
          phone = parts.length > 10 ? ClassService.toArabicDigits(parts[10]).trim() : '';
          if (parts.length > 11 && parts[11].isNotEmpty) {
            final parsedShift = ClassService.normalizeShift(parts[11]);
            if (parsedShift != null) {
              shift = parsedShift;
            }
          }
        } else {
          gender = parts.length > 2 && parts[2].isNotEmpty ? parts[2] : 'ប្រុស';
          dob = parts.length > 3 ? ClassService.toArabicDigits(parts[3]).trim() : '';
          email = parts.length > 4 ? ClassService.toArabicDigits(parts[4]).trim().toLowerCase() : '';
          dept = parts.length > 5 && parts[5].isNotEmpty
              ? parts[5]
              : (batchDeptCtrl.text.trim().isNotEmpty ? batchDeptCtrl.text.trim() : ClassService.presetDepartments.first);
          phone = parts.length > 6 ? ClassService.toArabicDigits(parts[6]).trim() : '';
          if (parts.length > 7) latinName = parts[7];
        }

        dept = ClassService.normalizeDepartment(dept);
        if (email.isEmpty || !email.contains('@')) {
          email = generateStudentEmail(latinName, code);
        }

        final codeKey = normKey(code);
        final nameKey = normKey(name);
        final emailKey = normKey(email);

        if (existingCodes.contains(codeKey) || existingNames.contains(nameKey) || existingEmails.contains(emailKey)) {
          warnings.add('$code — $name (${AppLanguage.tr('មានក្នុងប្រព័ន្ធរួចហើយ', 'Already in system')})');
          continue;
        }
        if (seenCodes.contains(codeKey) || seenNames.contains(nameKey) || seenEmails.contains(emailKey)) {
          warnings.add('$code — $name (${AppLanguage.tr('ស្ទួនគ្នាក្នុង File', 'Duplicate in file')})');
          continue;
        }

        seenCodes.add(codeKey);
        seenNames.add(nameKey);
        seenEmails.add(emailKey);

        list.add({
          'student_code': code,
          'name': name,
          if (latinName.isNotEmpty) 'latin_name': latinName,
          'gender': gender,
          'date_of_birth': dob,
          'email': email,
          'department': dept,
          'generation': gen,
          'intake_year': intake,
          'year_level': yearLevel,
          'shift': shift,
          'status': 'active',
          'phone': phone,
        });
      }

      setDlgState(() {
        parsedStudents = list;
        duplicateWarnings = warnings;
      });
    }

    void parseCsv(String text, void Function(void Function()) setDlgState) {
      final cleanText = text.replaceFirst('\uFEFF', '');
      final lines = cleanText.split(RegExp(r'\r?\n')).where((l) => l.trim().isNotEmpty).toList();
      final rows = lines.map((l) => l.split(',').toList()).toList();
      processRows(rows, setDlgState);
    }

    void downloadExcelTemplate() {
      final excel = Excel.createExcel();
      final sheetName = excel.getDefaultSheet() ?? 'Sheet1';
      final sheet = excel[sheetName];

      final headers = [
        'Student Code',
        'Full Name',
        'Latin Name',
        'Gender',
        'Date of Birth',
        'Email',
        'Department',
        'Generation',
        'Intake Year',
        'Year Level',
        'Phone',
        'Shift',
      ];
      sheet.appendRow(headers.map((h) => TextCellValue(h)).toList());

      final sample = [
        'IT20-001',
        'កាទិក វីរ៉ាច',
        'KATHIK VIRAJ',
        'ប្រុស',
        '2005-06-06',
        'kathik.viraj@scanin.app',
        'ព័ត៌មានវិទ្យា (IT)',
        'ជំនាន់ទី 20 (Gen 20)',
        '2023',
        '4',
        '012345001',
        'weekday_morning',
      ];
      sheet.appendRow(sample.map((v) => TextCellValue(v)).toList());

      final savedBytes = excel.encode();
      if (savedBytes != null) {
        downloadBytesFile(
          bytes: Uint8List.fromList(savedBytes),
          filename: 'student_import_template.xlsx',
          mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
      }
    }

    Excel decodeExcelBytesSafely(Uint8List bytes) {
      try {
        return Excel.decodeBytes(bytes);
      } catch (_) {
        // excel 4.0.6 throws a null check error when xl/_rels/*.rels uses Target="/xl/...".
        final sourceArchive = ZipDecoder().decodeBytes(bytes);
        final fixedArchive = Archive();

        for (final file in sourceArchive.files) {
          if (!file.isFile) {
            continue;
          }
          file.decompress();
          final lowerName = file.name.toLowerCase();
          if (lowerName.endsWith('.rels') && lowerName.startsWith('xl/_rels/')) {
            var relsXml = utf8.decode(file.content, allowMalformed: true);
            relsXml = relsXml
                .replaceAll('\\', '/')
                .replaceAll('Target="/xl/', 'Target="')
                .replaceAll('Target="./', 'Target="');
            final encoded = utf8.encode(relsXml);
            fixedArchive.addFile(ArchiveFile(file.name, encoded.length, encoded));
          } else {
            fixedArchive.addFile(
              ArchiveFile(file.name, file.content.length, file.content),
            );
          }
        }

        final fixedBytes = ZipEncoder().encode(fixedArchive);
        if (fixedBytes == null) {
          return Excel.decodeBytes(bytes);
        }
        return Excel.decodeBytes(fixedBytes);
      }
    }

    Future<void> pickAndParseFile(void Function(void Function()) setDlgState) async {
      final picked = await pickFileBytes(accept: '.xlsx,.xls,.csv,.txt');
      if (picked == null) return;

      final lowerName = picked.name.toLowerCase();
      if (lowerName.endsWith('.xlsx') || lowerName.endsWith('.xls')) {
        try {
          final excel = decodeExcelBytesSafely(picked.bytes);
          if (excel.tables.isEmpty) {
            throw Exception(AppLanguage.tr('មិនមាន Sheet ទិន្នន័យក្នុង File Excel ទេ', 'No worksheet found in Excel file'));
          }
          final sheetName = excel.tables.keys.first;
          final table = excel.tables[sheetName];
          if (table != null) {
            final rows = <List<String>>[];
            for (final row in table.rows) {
              final strRow = <String>[];
              for (final cell in row) {
                final text = cell?.value?.toString() ?? '';
                strRow.add(text.trim());
              }
              if (strRow.any((v) => v.isNotEmpty)) {
                rows.add(strRow);
              }
            }
            csvTextCtrl.text = rows.map((r) => r.join(',')).join('\n');
            setDlgState(() => selectedFileName = picked.name);
            processRows(rows, setDlgState);
          }
        } catch (e) {
          if (mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(
                content: Text(AppLanguage.tr('មិនអាចអាន File Excel បានទេ៖ $e', 'Failed to read Excel file: $e')),
                backgroundColor: AppColors.error,
              ),
            );
          }
        }
      } else {
        final content = utf8.decode(picked.bytes, allowMalformed: true);
        csvTextCtrl.text = content.replaceFirst('\uFEFF', '');
        setDlgState(() => selectedFileName = picked.name);
        parseCsv(content, setDlgState);
      }
    }

    final imported = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setDlgState) {
            final isDark = Theme.of(context).brightness == Brightness.dark;
            final textCol = isDark ? Colors.white : AppColors.textPrimary;

            return AlertDialog(
              backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              title: Row(
                children: [
                  Container(
                    padding: const EdgeInsets.all(8),
                    decoration: BoxDecoration(
                      color: const Color(0xFF16A34A).withValues(alpha: 0.15),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(Icons.file_upload_outlined, color: Color(0xFF16A34A), size: 24),
                  ),
                  const SizedBox(width: 12),
                  Text(
                    AppLanguage.tr('Import បញ្ជីសិស្សពី Excel / CSV', 'Import Students from Excel/CSV'),
                    style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold, color: textCol),
                  ),
                ],
              ),
              content: SizedBox(
                width: 620,
                child: SingleChildScrollView(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [

                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0)),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              AppLanguage.tr('កំណត់តម្លៃរួម (ពេលជួរឈរក្នុង File មិនមាន)៖', 'Batch Defaults (when omitted in CSV):'),
                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                            ),
                            const SizedBox(height: 10),
                            Row(
                              children: [
                                Expanded(
                                  flex: 3,
                                  child: EditableComboField(
                                    controller: batchGenCtrl,
                                    labelText: AppLanguage.tr('ជំនាន់រួម (Generation)', 'Batch Generation'),
                                    hintText: 'ឧ. ជំនាន់ទី 16 (Gen 16)',
                                    suggestions: genOptions,
                                    onChanged: (_) => parseCsv(csvTextCtrl.text, setDlgState),
                                  ),
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  flex: 2,
                                  child: EditableComboField(
                                    controller: batchIntakeCtrl,
                                    labelText: AppLanguage.tr('ចាប់ពីឆ្នាំ', 'Intake Year'),
                                    hintText: 'ឧ. 2024',
                                    keyboardType: TextInputType.number,
                                    suggestions: intakeOptions,
                                    onChanged: (val) {
                                      final cleanVal = ClassService.toArabicDigits(val).trim();
                                      if (cleanVal.length == 4 && int.tryParse(cleanVal) != null) {
                                        setDlgState(() {
                                          batchYearLevel = ClassService.suggestYearLevelFromIntake(cleanVal);
                                        });
                                      }
                                      parseCsv(csvTextCtrl.text, setDlgState);
                                    },
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 10),
                            Row(
                              children: [
                                Expanded(
                                  child: DropdownButtonFormField<int>(
                                    key: ValueKey('import-yl-$batchYearLevel'),
                                    initialValue: batchYearLevel,
                                    decoration: InputDecoration(
                                      labelText: AppLanguage.tr('ឆ្នាំទី (Year Level)', 'Year Level'),
                                      border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                                    ),
                                    items: ClassService.yearLevels.map(
                                      (y) => DropdownMenuItem(value: y, child: Text(ClassService.yearLevelLabel(y))),
                                    ).toList(),
                                    onChanged: (val) {
                                      if (val != null) {
                                        setDlgState(() => batchYearLevel = val);
                                        parseCsv(csvTextCtrl.text, setDlgState);
                                      }
                                    },
                                  ),
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: EditableComboField(
                                    controller: batchDeptCtrl,
                                    labelText: AppLanguage.tr('ដេប៉ាតឺម៉ង់លំនាំដើម', 'Default Dept'),
                                    hintText: 'ឧ. ព័ត៌មានវិទ្យា (IT) ឬវាយថ្មី',
                                    suggestions: deptOptions,
                                    onChanged: (_) => parseCsv(csvTextCtrl.text, setDlgState),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 10),
                            DropdownButtonFormField<String>(
                              isExpanded: true,
                              initialValue: batchShift,
                              decoration: InputDecoration(
                                labelText: AppLanguage.tr('វេនសិក្សាលំនាំដើម (Default Shift)', 'Default Study Shift'),
                                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                              ),
                              items: ClassService.presetShifts.map(
                                (sh) => DropdownMenuItem<String>(
                                  value: sh,
                                  child: Text(ClassService.shiftLabel(sh), overflow: TextOverflow.ellipsis),
                                ),
                              ).toList(),
                              onChanged: (val) {
                                if (val != null) {
                                  setDlgState(() => batchShift = val);
                                  parseCsv(csvTextCtrl.text, setDlgState);
                                }
                              },
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 12),
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF1F5F9),
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0)),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(
                                  AppLanguage.tr('ទម្រង់ជួរឈរ Excel / CSV៖', 'Excel / CSV Column Format:'),
                                  style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                                ),
                                Wrap(
                                  spacing: 4,
                                  children: [
                                    TextButton.icon(
                                      icon: const Icon(Icons.download_rounded, size: 15),
                                      label: Text(AppLanguage.tr('ទាញយក Template (.xlsx)', 'Download Template (.xlsx)'), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold)),
                                      style: TextButton.styleFrom(foregroundColor: const Color(0xFF16A34A)),
                                      onPressed: downloadExcelTemplate,
                                    ),
                                    TextButton.icon(
                                      icon: const Icon(Icons.copy_rounded, size: 14),
                                      label: Text(AppLanguage.tr('ចម្លង Header CSV', 'Copy CSV Header'), style: const TextStyle(fontSize: 12)),
                                      onPressed: () async {
                                        const headerTemplate = 'Student Code,Full Name,Latin Name,Gender,Date of Birth,Email,Department,Generation,Intake Year,Year Level,Phone\n'
                                            'IT20-001,កាទិក វីរ៉ាច,KATHIK VIRAJ,ប្រុស,2005-06-06,kathik.viraj@scanin.app,ព័ត៌មានវិទ្យា (IT),ជំនាន់ទី 20 (Gen 20),2023,4,012345001';
                                        await Clipboard.setData(const ClipboardData(text: headerTemplate));
                                        if (context.mounted) {
                                          ScaffoldMessenger.of(context).showSnackBar(
                                            SnackBar(
                                              content: Text(AppLanguage.tr(
                                                'បានចម្លងទម្រង់គំរូ CSV ទៅក្នុង Clipboard រួចរាល់!',
                                                'Copied CSV template to Clipboard!',
                                              )),
                                              backgroundColor: const Color(0xFF10B981),
                                              behavior: SnackBarBehavior.floating,
                                            ),
                                          );
                                        }
                                      },
                                    ),
                                  ],
                                ),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(
                              'Code, Name, Latin Name, Gender, DOB, Email, Dept, Generation, Intake Year, Year Level, Phone',
                              style: const TextStyle(fontSize: 11, color: AppColors.primary, fontFamily: 'monospace'),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 14),
                      Row(
                        children: [
                          ElevatedButton.icon(
                            icon: const Icon(Icons.folder_open_rounded, size: 18),
                            label: Text(AppLanguage.tr('ជ្រើសរើស File (.xlsx / .csv)', 'Choose File (.xlsx / .csv)')),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppColors.primary,
                              foregroundColor: Colors.white,
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                            ),
                            onPressed: () => pickAndParseFile(setDlgState),
                          ),
                          const SizedBox(width: 10),
                          if (selectedFileName != null)
                            Expanded(
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                decoration: BoxDecoration(
                                  color: const Color(0xFF16A34A).withValues(alpha: 0.12),
                                  borderRadius: BorderRadius.circular(8),
                                ),
                                child: Text(
                                  '📄 $selectedFileName',
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(color: Color(0xFF16A34A), fontWeight: FontWeight.w600, fontSize: 12),
                                ),
                              ),
                            )
                          else
                            Expanded(
                              child: Text(
                                AppLanguage.tr(
                                  'ឬបិទភ្ជាប់ (Paste) ទិន្នន័យខាងក្រោម៖',
                                  'Or paste rows below:',
                                ),
                                style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                              ),
                            ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      TextField(
                        controller: csvTextCtrl,
                        maxLines: 6,
                        onChanged: (val) => parseCsv(val, setDlgState),
                        decoration: InputDecoration(
                          hintText: AppLanguage.tr(
                            'បិទភ្ជាប់ (Paste) ទិន្នន័យ CSV ឬ Excel នៅទីនេះ...\nឧ. IT20-001,កាទិក វីរ៉ាច,KATHIK VIRAJ,ប្រុស,2005-06-06,kathik.viraj@scanin.app,ព័ត៌មានវិទ្យា (IT),ជំនាន់ទី 20 (Gen 20),2023,4,012345001',
                            'Paste CSV or Excel rows here...\ne.g. IT20-001,កាទិក វីរ៉ាច,KATHIK VIRAJ,ប្រុស,2005-06-06,kathik.viraj@scanin.app,IT,Gen 20,2023,4,012345001',
                          ),
                          border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                          contentPadding: const EdgeInsets.all(12),
                        ),
                        style: const TextStyle(fontFamily: 'monospace', fontSize: 13),
                      ),
                      const SizedBox(height: 12),
                      Row(
                        children: [
                          Icon(
                            parsedStudents.isNotEmpty ? Icons.check_circle_rounded : Icons.info_outline_rounded,
                            color: parsedStudents.isNotEmpty ? const Color(0xFF16A34A) : AppColors.textSecondary,
                            size: 18,
                          ),
                          const SizedBox(width: 8),
                          Text(
                            AppLanguage.tr(
                              'រកឃើញសិស្សត្រឹមត្រូវ៖ ${parsedStudents.length} នាក់',
                              'Detected valid students: ${parsedStudents.length}',
                            ),
                            style: TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.bold,
                              color: parsedStudents.isNotEmpty ? const Color(0xFF16A34A) : AppColors.textSecondary,
                            ),
                          ),
                        ],
                      ),
                      if (duplicateWarnings.isNotEmpty) ...[
                        const SizedBox(height: 10),
                        Container(
                          padding: const EdgeInsets.all(10),
                          decoration: BoxDecoration(
                            color: const Color(0xFFF59E0B).withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: const Color(0xFFF59E0B).withValues(alpha: 0.45)),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  const Icon(Icons.warning_amber_rounded, color: Color(0xFFD97706), size: 18),
                                  const SizedBox(width: 6),
                                  Text(
                                    AppLanguage.tr(
                                      'រកឃើញឈ្មោះ/កូដស្ទួនចំនួន ${duplicateWarnings.length} នាក់ (ត្រូវបានរំលងស្វ័យប្រវត្តិ)៖',
                                      'Skipped ${duplicateWarnings.length} duplicate entries:',
                                    ),
                                    style: const TextStyle(color: Color(0xFFD97706), fontWeight: FontWeight.bold, fontSize: 12.5),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 6),
                              ...duplicateWarnings.take(5).map(
                                    (w) => Text('• $w', style: const TextStyle(fontSize: 11.5, color: Color(0xFFB45309))),
                                  ),
                              if (duplicateWarnings.length > 5)
                                Text(
                                  AppLanguage.tr(
                                    '... និង ${duplicateWarnings.length - 5} នាក់ទៀត',
                                    '... and ${duplicateWarnings.length - 5} more',
                                  ),
                                  style: const TextStyle(fontSize: 11, fontStyle: FontStyle.italic, color: Color(0xFFB45309)),
                                ),
                            ],
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(ctx, false),
                  child: Text(AppLanguage.tr('បោះបង់', 'Cancel')),
                ),
                ElevatedButton.icon(
                  icon: const Icon(Icons.cloud_upload_rounded, size: 18),
                  label: Text(AppLanguage.tr('បញ្ជាក់ការ Import', 'Confirm Import')),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF16A34A),
                    foregroundColor: Colors.white,
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                  ),
                  onPressed: parsedStudents.isEmpty
                      ? null
                      : () async {
                          final result = await ClassService.importStudents(parsedStudents);
                          if (ctx.mounted) {
                            if (result['success'] == true) {
                              Navigator.pop(ctx, true);
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  content: Text(result['message'] as String),
                                  backgroundColor: AppColors.success,
                                ),
                              );
                            } else {
                              ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(
                                  content: Text(result['message'] as String),
                                  backgroundColor: AppColors.error,
                                ),
                              );
                            }
                          }
                        },
                ),
              ],
            );
          },
        );
      },
    );

    if (imported == true) {
      await _loadStudents();
    }
  }

  Future<void> _confirmPromoteStudents() async {
    final filterDesc = [
      ?_filterGeneration,
      if (_filterIntakeYear != null) 'ចាប់ពី $_filterIntakeYear',
      if (_filterYearLevel != null) 'ឆ្នាំទី $_filterYearLevel',
      ?_filterDepartment,
    ].join(' · ');

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        final isDark = Theme.of(ctx).brightness == Brightness.dark;
        return AlertDialog(
          backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Row(
            children: [
              const Icon(Icons.trending_up_rounded, color: AppColors.primary, size: 26),
              const SizedBox(width: 10),
              Text(
                AppLanguage.tr('ដំឡើងឆ្នាំសិក្សាសិស្ស', 'Promote Student Year Level'),
                style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
              ),
            ],
          ),
          content: Text(
            filterDesc.isEmpty
                ? AppLanguage.tr(
                    'តើអ្នកចង់ដំឡើងឆ្នាំសិក្សា +1 ឆ្នាំ (ឆ្នាំទី ១→២, ២→៣, ៣→៤, ៤→៥) សម្រាប់សិស្សទាំងអស់ក្នុងប្រព័ន្ធមែនទេ?',
                    'Promote all students in Year 1-4 up by 1 year?',
                  )
                : AppLanguage.tr(
                    'តើអ្នកចង់ដំឡើងឆ្នាំសិក្សា +1 ឆ្នាំ សម្រាប់សិស្សតាមលក្ខខណ្ឌ ($filterDesc) មែនទេ?',
                    'Promote students matching ($filterDesc) up by 1 year?',
                  ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: Text(AppLanguage.tr('បោះបង់', 'Cancel')),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.primary,
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              onPressed: () => Navigator.pop(ctx, true),
              child: Text(AppLanguage.tr('បញ្ជាក់ដំឡើងឆ្នាំ', 'Promote Now')),
            ),
          ],
        );
      },
    );

    if (confirmed == true) {
      final result = await ClassService.promoteStudents(
        generation: _filterGeneration,
        intakeYear: _filterIntakeYear,
        department: _filterDepartment,
        fromYearLevel: _filterYearLevel,
      );
      if (result['success'] == true) {
        await _loadStudents();
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(result['message']?.toString() ?? ''),
            backgroundColor: result['success'] == true ? AppColors.success : AppColors.error,
          ),
        );
      }
    }
  }

  Future<void> _openBulkStatusDialog() async {
    String targetStatus = 'graduated';
    final filterDesc = [
      ?_filterGeneration,
      if (_filterIntakeYear != null) 'ចាប់ពី $_filterIntakeYear',
      if (_filterYearLevel != null) 'ឆ្នាំទី $_filterYearLevel',
      ?_filterDepartment,
    ].join(' · ');

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        return StatefulBuilder(
          builder: (context, setDlgState) {
            final isDark = Theme.of(ctx).brightness == Brightness.dark;
            return AlertDialog(
              backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
              title: Row(
                children: [
                  const Icon(Icons.workspace_premium_rounded, color: Color(0xFF0284C7), size: 26),
                  const SizedBox(width: 10),
                  Text(
                    AppLanguage.tr('ប្តូរស្ថានភាពសិស្សជាក្រុម', 'Batch Update Student Status'),
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 17),
                  ),
                ],
              ),
              content: SizedBox(
                width: 440,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      filterDesc.isEmpty
                          ? AppLanguage.tr(
                              'កំណត់ស្ថានភាពសម្រាប់សិស្សទាំងអស់ (ទិន្នន័យត្រូវបានរក្សាទុកក្នុងរបាយការណ៍ប្រវត្តិសាស្ត្ររហូត)៖',
                              'Update status for all students (all records remain preserved in historical stats):',
                            )
                          : AppLanguage.tr(
                              'កំណត់ស្ថានភាពសម្រាប់សិស្សតាមលក្ខខណ្ឌ ($filterDesc)៖',
                              'Update status for students matching ($filterDesc):',
                            ),
                      style: const TextStyle(fontSize: 13),
                    ),
                    const SizedBox(height: 14),
                    DropdownButtonFormField<String>(
                      isExpanded: true,
                      initialValue: targetStatus,
                      decoration: InputDecoration(
                        labelText: AppLanguage.tr('ជ្រើសរើសស្ថានភាពថ្មី', 'New Status'),
                        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                      ),
                      items: ClassService.presetStatuses
                          .map((s) => DropdownMenuItem<String>(
                                value: s,
                                child: Text(ClassService.studentStatusLabel(s)),
                              ))
                          .toList(),
                      onChanged: (val) {
                        if (val != null) setDlgState(() => targetStatus = val);
                      },
                    ),
                  ],
                ),
              ),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(ctx, false),
                  child: Text(AppLanguage.tr('បោះបង់', 'Cancel')),
                ),
                ElevatedButton(
                  style: ElevatedButton.styleFrom(
                    backgroundColor: const Color(0xFF0284C7),
                    foregroundColor: Colors.white,
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                  ),
                  onPressed: () => Navigator.pop(ctx, true),
                  child: Text(AppLanguage.tr('រក្សាទុកស្ថានភាព', 'Apply Status')),
                ),
              ],
            );
          },
        );
      },
    );

    if (confirmed == true) {
      final result = await ClassService.bulkUpdateStudentStatus(
        status: targetStatus,
        generation: _filterGeneration,
        intakeYear: _filterIntakeYear,
        department: _filterDepartment,
        yearLevel: _filterYearLevel,
      );
      if (result['success'] == true) {
        await _loadStudents();
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(result['message']?.toString() ?? ''),
            backgroundColor: result['success'] == true ? AppColors.success : AppColors.error,
          ),
        );
      }
    }
  }

  Future<void> _confirmDeleteStudent(Map<String, dynamic> stu) async {
    final id = stu['id'] as int;
    final name = stu['name'] ?? 'Student #$id';
    final code = stu['student_code'] ?? '';

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) {
        final isDark = Theme.of(ctx).brightness == Brightness.dark;
        return AlertDialog(
          backgroundColor: isDark ? const Color(0xFF1E293B) : Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: Row(
            children: [
              const Icon(Icons.warning_amber_rounded, color: AppColors.error, size: 28),
              const SizedBox(width: 10),
              Text(
                AppLanguage.tr('បញ្ជាក់ការលុបគណនីសិស្ស', 'Confirm Delete Student'),
                style: const TextStyle(fontWeight: FontWeight.bold),
              ),
            ],
          ),
          content: Text(
            AppLanguage.tr(
              'តើអ្នកពិតជាចង់លុបគណនីសិស្ស "$name ($code)" នេះមែនទេ? រាល់កំណត់ត្រាវត្តមានទាំងអស់របស់សិស្សនេះនឹងត្រូវលុបចេញពីប្រព័ន្ធផងដែរ!',
              'Are you sure you want to delete student "$name ($code)"? All attendance records belonging to this student will also be removed!',
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: Text(AppLanguage.tr('បោះបង់', 'Cancel')),
            ),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.error,
                foregroundColor: Colors.white,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              onPressed: () => Navigator.pop(ctx, true),
              child: Text(AppLanguage.tr('លុបគណនី', 'Delete Account')),
            ),
          ],
        );
      },
    );

    if (confirmed == true) {
      final result = await ClassService.deleteStudent(id);
      if (result['success'] == true) {
        await _loadStudents();
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              content: Text(AppLanguage.tr('បានលុបគណនីសិស្សដោយជោគជ័យ!', 'Student deleted successfully!')),
              backgroundColor: AppColors.success,
            ),
          );
        }
      } else {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              content: Text(result['message'] as String? ?? 'មិនអាចលុបបានទេ'),
              backgroundColor: AppColors.error,
            ),
          );
        }
      }
    }
  }

  Future<void> _confirmResetDevice(Map<String, dynamic> stu) async {
    final id = stu['id'] as int;
    final name = stu['name']?.toString() ?? 'Unknown';
    final code = stu['student_code']?.toString() ?? '';

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
        title: Row(
          children: [
            const Icon(Icons.phonelink_erase_rounded, color: Color(0xFFF59E0B)),
            const SizedBox(width: 8),
            Text(AppLanguage.tr('Reset Device ID', 'Reset Device ID')),
          ],
        ),
        content: Text(
          AppLanguage.tr(
            'តើអ្នកចង់ដោះលែងការភ្ជាប់ទូរស័ព្ទ (Reset Device ID) របស់សិស្ស "$name ($code)" ដើម្បីឱ្យគាត់អាចភ្ជាប់ទូរស័ព្ទថ្មីបានមែនទេ?',
            'Reset bound device for "$name ($code)" so they can bind a new phone?',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: Text(AppLanguage.tr('បោះបង់', 'Cancel')),
          ),
          ElevatedButton(
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFFF59E0B),
              foregroundColor: Colors.white,
              shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
            ),
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(AppLanguage.tr('Reset Device', 'Reset Device')),
          ),
        ],
      ),
    );

    if (confirmed == true) {
      final result = await ClassService.resetStudentDevice(id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(result['message'] as String? ?? ''),
          backgroundColor: result['success'] == true ? AppColors.success : AppColors.error,
          behavior: SnackBarBehavior.floating,
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final cardBg = isDark ? const Color(0xFF1E293B) : Colors.white;
    final borderCol = isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0);
    final textCol = isDark ? Colors.white : AppColors.textPrimary;
    final subTextCol = isDark ? const Color(0xFF94A3B8) : AppColors.textSecondary;
    final isAdmin = _currentUser?.isAdmin == true;

    if (!isAdmin && !_isLoading) {
      return AdminScaffold(
        title: AppLanguage.tr('គ្មានសិទ្ធិ (Access Denied)', 'Access Denied'),
        currentRoute: AppRoutes.students,
        body: Center(
          child: Text(
            AppLanguage.tr(
              'ទំព័រនេះសម្រាប់តែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះ។',
              'This page is for Admins only.',
            ),
            style: const TextStyle(color: AppColors.error, fontSize: 15),
          ),
        ),
      );
    }

    return AdminScaffold(
      title: AppLanguage.tr('គ្រប់គ្រងសិស្ស/និស្សិត (Students Management)', 'Students Management'),
      currentRoute: AppRoutes.students,
      body: _isLoading
          ? const Center(child: CircularProgressIndicator(color: AppColors.primary))
          : RefreshIndicator(
              onRefresh: _loadStudents,
              child: ListView(
                padding: EdgeInsets.all(MediaQuery.of(context).size.width < 768 ? 16 : 32),
                children: [
                  Container(
                    decoration: BoxDecoration(
                      color: cardBg,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: borderCol),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [

                        Padding(
                          padding: const EdgeInsets.all(20),
                          child: LayoutBuilder(
                            builder: (context, constraints) {
                              final isNarrow = constraints.maxWidth < 750;
                              final actionButtons = [
                                OutlinedButton.icon(
                                  icon: const Icon(Icons.workspace_premium_outlined, size: 18),
                                  label: Text(AppLanguage.tr('ប្តូរស្ថានភាព', 'Batch Status')),
                                  style: OutlinedButton.styleFrom(
                                    foregroundColor: const Color(0xFF0284C7),
                                    side: const BorderSide(color: Color(0xFF0284C7)),
                                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                  ),
                                  onPressed: _openBulkStatusDialog,
                                ),
                                OutlinedButton.icon(
                                  icon: const Icon(Icons.trending_up_rounded, size: 18),
                                  label: Text(AppLanguage.tr('ដំឡើងឆ្នាំសិក្សា', 'Promote Year')),
                                  style: OutlinedButton.styleFrom(
                                    foregroundColor: AppColors.primary,
                                    side: const BorderSide(color: AppColors.primary),
                                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                  ),
                                  onPressed: _confirmPromoteStudents,
                                ),
                                ElevatedButton.icon(
                                  icon: const Icon(Icons.file_upload_outlined, size: 18),
                                  label: Text(AppLanguage.tr('Import Excel / CSV', 'Import Excel/CSV')),
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: const Color(0xFF16A34A),
                                    foregroundColor: Colors.white,
                                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                  ),
                                  onPressed: _openImportStudentsDialog,
                                ),
                                ElevatedButton.icon(
                                  icon: const Icon(Icons.person_add_alt_1_rounded, size: 18),
                                  label: Text(AppLanguage.tr('+ បង្កើតគណនីសិស្សថ្មី', 'Add Student')),
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: AppColors.primary,
                                    foregroundColor: Colors.white,
                                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
                                  ),
                                  onPressed: _openCreateStudentDialog,
                                ),
                                IconButton(
                                  tooltip: 'Refresh',
                                  icon: const Icon(Icons.refresh_rounded),
                                  onPressed: _loadStudents,
                                ),
                              ];

                              if (isNarrow) {
                                return Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      AppLanguage.tr('បញ្ជីសិស្ស/និស្សិតទាំងអស់', 'All Students in System'),
                                      style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: textCol),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      AppLanguage.tr(
                                        'សាលាជាអ្នកបង្កើតគណនី (Email/Password) ឱ្យសិស្សយកទៅ Login លើ Mobile App ដើម្បីស្កេនវត្តមាន',
                                        'Admin provisions student accounts with email & password for mobile scanning app',
                                      ),
                                      style: TextStyle(fontSize: 12, color: subTextCol),
                                    ),
                                    const SizedBox(height: 14),
                                    Wrap(
                                      spacing: 8,
                                      runSpacing: 8,
                                      crossAxisAlignment: WrapCrossAlignment.center,
                                      children: actionButtons,
                                    ),
                                  ],
                                );
                              }

                              return Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          AppLanguage.tr('បញ្ជីសិស្ស/និស្សិតទាំងអស់', 'All Students in System'),
                                          style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: textCol),
                                        ),
                                        const SizedBox(height: 4),
                                        Text(
                                          AppLanguage.tr(
                                            'សាលាជាអ្នកបង្កើតគណនី (Email/Password) ឱ្យសិស្សយកទៅ Login លើ Mobile App ដើម្បីស្កេនវត្តមាន',
                                            'Admin provisions student accounts with email & password for mobile scanning app',
                                          ),
                                          style: TextStyle(fontSize: 12, color: subTextCol),
                                        ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(width: 16),
                                  Wrap(
                                    spacing: 8,
                                    runSpacing: 8,
                                    crossAxisAlignment: WrapCrossAlignment.center,
                                    children: actionButtons,
                                  ),
                                ],
                              );
                            },
                          ),
                        ),
                        const Divider(height: 1),

                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
                          child: Wrap(
                            spacing: 12,
                            runSpacing: 10,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              AdminSearchField(
                                controller: _searchCtrl,
                                hintText: AppLanguage.tr('ស្វែងរកឈ្មោះ, កូដ, Email...', 'Search name, code, email...'),
                                onChanged: (val) {
                                  _searchQuery = val;
                                  _searchDebounce?.cancel();
                                  _searchDebounce = Timer(const Duration(milliseconds: 350), () {
                                    _loadStudents(page: 1);
                                  });
                                },
                                onClear: () {
                                  _searchDebounce?.cancel();
                                  setState(() {
                                    _searchCtrl.clear();
                                    _searchQuery = '';
                                  });
                                  _loadStudents(page: 1);
                                },
                              ),
                              SizedBox(
                                width: 210,
                                child: DropdownButtonFormField<String?>(
                                  isExpanded: true,
                                  initialValue: _filterGeneration,
                                  decoration: InputDecoration(
                                    labelText: AppLanguage.tr('ច្រោះតាមជំនាន់', 'Filter Generation'),
                                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                  ),
                                  items: [
                                    DropdownMenuItem<String?>(
                                      value: null,
                                      child: Text(AppLanguage.tr('គ្រប់ជំនាន់ (All)', 'All Generations')),
                                    ),
                                    ...ClassService.buildGenerationOptions(_availableGenerations).map(
                                      (g) => DropdownMenuItem<String?>(value: g, child: Text(g, overflow: TextOverflow.ellipsis)),
                                    ),
                                  ],
                                  onChanged: (val) {
                                    setState(() => _filterGeneration = val);
                                    _loadStudents(page: 1);
                                  },
                                ),
                              ),
                              SizedBox(
                                width: 150,
                                child: DropdownButtonFormField<String?>(
                                  isExpanded: true,
                                  initialValue: _filterIntakeYear,
                                  decoration: InputDecoration(
                                    labelText: AppLanguage.tr('ចាប់ពីឆ្នាំ', 'Start Year'),
                                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                  ),
                                  items: [
                                    DropdownMenuItem<String?>(
                                      value: null,
                                      child: Text(AppLanguage.tr('គ្រប់ឆ្នាំ', 'All Years')),
                                    ),
                                    ...ClassService.buildIntakeYearOptions(_availableIntakeYears).map(
                                      (y) => DropdownMenuItem<String?>(value: y, child: Text(y)),
                                    ),
                                  ],
                                  onChanged: (val) {
                                    setState(() => _filterIntakeYear = val);
                                    _loadStudents(page: 1);
                                  },
                                ),
                              ),
                              SizedBox(
                                width: 170,
                                child: DropdownButtonFormField<int?>(
                                  isExpanded: true,
                                  initialValue: _filterYearLevel,
                                  decoration: InputDecoration(
                                    labelText: AppLanguage.tr('ឆ្នាំទី', 'Year Level'),
                                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                  ),
                                  items: [
                                    DropdownMenuItem<int?>(
                                      value: null,
                                      child: Text(AppLanguage.tr('គ្រប់ឆ្នាំទី (1-5)', 'All Levels')),
                                    ),
                                    ...ClassService.yearLevels.map(
                                      (y) => DropdownMenuItem<int?>(value: y, child: Text(ClassService.yearLevelLabel(y))),
                                    ),
                                  ],
                                  onChanged: (val) {
                                    setState(() => _filterYearLevel = val);
                                    _loadStudents(page: 1);
                                  },
                                ),
                              ),
                              SizedBox(
                                width: 220,
                                child: DropdownButtonFormField<String?>(
                                  isExpanded: true,
                                  initialValue: _filterDepartment,
                                  decoration: InputDecoration(
                                    labelText: AppLanguage.tr('ដេប៉ាតឺម៉ង់', 'Department'),
                                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                  ),
                                  items: [
                                    DropdownMenuItem<String?>(
                                      value: null,
                                      child: Text(AppLanguage.tr('គ្រប់ដេប៉ាតឺម៉ង់', 'All Departments')),
                                    ),
                                    ...ClassService.buildDepartmentOptions().map(
                                      (d) => DropdownMenuItem<String?>(value: d, child: Text(d, overflow: TextOverflow.ellipsis)),
                                    ),
                                  ],
                                  onChanged: (val) {
                                    setState(() => _filterDepartment = val);
                                    _loadStudents(page: 1);
                                  },
                                ),
                              ),
                              SizedBox(
                                width: 190,
                                child: DropdownButtonFormField<String?>(
                                  isExpanded: true,
                                  initialValue: _filterShift,
                                  decoration: InputDecoration(
                                    labelText: AppLanguage.tr('វេនសិក្សា', 'Shift'),
                                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                  ),
                                  items: [
                                    DropdownMenuItem<String?>(
                                      value: null,
                                      child: Text(AppLanguage.tr('គ្រប់វេន', 'All Shifts')),
                                    ),
                                    ...ClassService.presetShifts.map(
                                      (sh) => DropdownMenuItem<String?>(
                                        value: sh,
                                        child: Text(ClassService.shiftLabel(sh), overflow: TextOverflow.ellipsis),
                                      ),
                                    ),
                                  ],
                                  onChanged: (val) {
                                    setState(() => _filterShift = val);
                                    _loadStudents(page: 1);
                                  },
                                ),
                              ),
                              SizedBox(
                                width: 195,
                                child: DropdownButtonFormField<String?>(
                                  isExpanded: true,
                                  initialValue: _filterStatus,
                                  decoration: InputDecoration(
                                    labelText: AppLanguage.tr('ស្ថានភាព', 'Status'),
                                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                  ),
                                  items: [
                                    DropdownMenuItem<String?>(
                                      value: null,
                                      child: Text(AppLanguage.tr('គ្រប់ស្ថានភាព', 'All Statuses')),
                                    ),
                                    ...ClassService.presetStatuses.map(
                                      (s) => DropdownMenuItem<String?>(
                                        value: s,
                                        child: Text(ClassService.studentStatusLabel(s), overflow: TextOverflow.ellipsis),
                                      ),
                                    ),
                                  ],
                                  onChanged: (val) {
                                    setState(() => _filterStatus = val);
                                    _loadStudents(page: 1);
                                  },
                                ),
                              ),
                              if (_filterGeneration != null ||
                                  _filterIntakeYear != null ||
                                  _filterYearLevel != null ||
                                  _filterShift != null ||
                                  _filterDepartment != null ||
                                  _filterStatus != null ||
                                  (_searchQuery != null && _searchQuery!.trim().isNotEmpty))
                                TextButton.icon(
                                  icon: const Icon(Icons.clear_rounded, size: 16),
                                  label: Text(AppLanguage.tr('សម្អាត', 'Clear')),
                                  onPressed: () {
                                    _searchDebounce?.cancel();
                                    setState(() {
                                      _searchCtrl.clear();
                                      _searchQuery = '';
                                      _filterGeneration = null;
                                      _filterIntakeYear = null;
                                      _filterYearLevel = null;
                                      _filterShift = null;
                                      _filterDepartment = null;
                                      _filterStatus = null;
                                    });
                                    _loadStudents(page: 1);
                                  },
                                ),
                            ],
                          ),
                        ),
                        const Divider(height: 1),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                          color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                          child: Wrap(
                            spacing: 16,
                            runSpacing: 8,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              Text(
                                '${AppLanguage.tr('សរុប', 'Total')}: $_totalCount ${AppLanguage.tr('នាក់', '')}',
                                style: TextStyle(fontSize: 13, fontWeight: FontWeight.bold, color: textCol),
                              ),
                              Text(
                                '${AppLanguage.tr('ប្រុស', 'Male')}: $_maleCount',
                                style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: Color(0xFF2563EB)),
                              ),
                              Text(
                                '${AppLanguage.tr('ស្រី', 'Female')}: $_femaleCount',
                                style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: Color(0xFFEC4899)),
                              ),
                              TextButton.icon(
                                onPressed: () => Navigator.pushNamed(context, AppRoutes.studentStats),
                                icon: const Icon(Icons.pie_chart_outline_rounded, size: 16),
                                label: Text(AppLanguage.tr('មើលក្រាហ្វលម្អិត', 'View Charts')),
                                style: TextButton.styleFrom(
                                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                                  minimumSize: Size.zero,
                                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                ),
                              ),
                              if (_isPageLoading)
                                const SizedBox(
                                  width: 14,
                                  height: 14,
                                  child: CircularProgressIndicator(strokeWidth: 2),
                                ),
                            ],
                          ),
                        ),
                        const Divider(height: 1),

                        if (_students.isEmpty)
                          Padding(
                            padding: const EdgeInsets.all(40),
                            child: Center(
                              child: Column(
                                children: [
                                  Icon(Icons.school_outlined, size: 48, color: subTextCol),
                                  const SizedBox(height: 12),
                                  Text(
                                    AppLanguage.tr('មិនទាន់មានទិន្នន័យសិស្សនៅឡើយទេ', 'No students found in system'),
                                    style: TextStyle(color: subTextCol, fontSize: 14),
                                  ),
                                ],
                              ),
                            ),
                          )
                        else
                          LayoutBuilder(
                            builder: (context, tableConstraints) {
                              return ScrollConfiguration(
                                behavior: ScrollConfiguration.of(context).copyWith(
                                  dragDevices: {
                                    PointerDeviceKind.touch,
                                    PointerDeviceKind.mouse,
                                    PointerDeviceKind.trackpad,
                                    PointerDeviceKind.stylus,
                                  },
                                ),
                                child: Scrollbar(
                                  controller: _horizontalScrollCtrl,
                                  thumbVisibility: true,
                                  trackVisibility: true,
                                  child: SingleChildScrollView(
                                    controller: _horizontalScrollCtrl,
                                    scrollDirection: Axis.horizontal,
                                    child: ConstrainedBox(
                                      constraints: BoxConstraints(minWidth: tableConstraints.maxWidth),
                                      child: DataTable(
                                        columnSpacing: 18,
                                        horizontalMargin: 14,
                                        headingRowColor: WidgetStateProperty.all(
                                          isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                                        ),
                                        columns: [
                                          DataColumn(label: Text(AppLanguage.tr('ID', 'ID'))),
                                          DataColumn(label: Text(AppLanguage.tr('អត្តលេខសិស្ស', 'Student ID'))),
                                          DataColumn(label: Text(AppLanguage.tr('ឈ្មោះសិស្ស', 'Student Name'))),
                                          DataColumn(label: Text(AppLanguage.tr('ភេទ', 'Gender'))),
                                          DataColumn(label: Text(AppLanguage.tr('ថ្ងៃកំណើត', 'DOB'))),
                                          DataColumn(label: Text(AppLanguage.tr('អ៊ីមែល', 'Email'))),
                                          DataColumn(label: Text(AppLanguage.tr('ដេប៉ាតឺម៉ង់', 'Department'))),
                                          DataColumn(label: Text(AppLanguage.tr('ជំនាន់ / ឆ្នាំទី', 'Generation / Year'))),
                                          DataColumn(label: Text(AppLanguage.tr('ស្ថានភាព', 'Status'))),
                                          DataColumn(label: Text(AppLanguage.tr('លេខទូរស័ព្ទ', 'Phone'))),
                                          DataColumn(
                                            label: Padding(
                                              padding: const EdgeInsets.only(right: 16),
                                              child: Text(AppLanguage.tr('សកម្មភាព (Actions)', 'Actions')),
                                            ),
                                          ),
                                        ],
                                    rows: _students.map((stu) {
                                      final id = stu['id'];
                                      final code = stu['student_code'] ?? '-';
                                      final name = (stu['name'] ?? 'Student #$id').toString();
                                      final latinName = (stu['latin_name'] ?? '').toString();
                                      final gender = stu['gender'] ?? '-';
                                      final dob = stu['date_of_birth'] ?? '-';
                                      final isFemale = gender.toString().contains('ស្រី') || gender.toString().toLowerCase().contains('female');
                                      final email = stu['email'] ?? '-';
                                      final dept = stu['department'] ?? 'ទូទៅ (General)';
                                      final generation = (stu['generation'] ?? '').toString();
                                      final intakeYear = (stu['intake_year'] ?? '').toString();
                                      final yearLevel = stu['year_level'] is int
                                          ? stu['year_level'] as int
                                          : int.tryParse(stu['year_level']?.toString() ?? '');
                                      final status = (stu['status'] ?? 'active').toString().toLowerCase();
                                      final phone = stu['phone'] ?? '-';

                                      return DataRow(
                                        cells: [
                                          DataCell(Text('#$id')),
                                          DataCell(
                                            Container(
                                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                              decoration: BoxDecoration(
                                                color: AppColors.primary.withValues(alpha: 0.12),
                                                borderRadius: BorderRadius.circular(6),
                                              ),
                                              child: Text(
                                                code.toString(),
                                                style: const TextStyle(fontWeight: FontWeight.bold, color: AppColors.primary),
                                              ),
                                            ),
                                          ),
                                          DataCell(
                                            Row(
                                              mainAxisSize: MainAxisSize.min,
                                              children: [
                                                CircleAvatar(
                                                  radius: 14,
                                                  backgroundColor: isFemale ? Colors.pink : AppColors.primary,
                                                  child: Text(
                                                    name.isNotEmpty ? name[0].toUpperCase() : 'S',
                                                    style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.bold),
                                                  ),
                                                ),
                                                const SizedBox(width: 8),
                                                Column(
                                                  mainAxisAlignment: MainAxisAlignment.center,
                                                  crossAxisAlignment: CrossAxisAlignment.start,
                                                  children: [
                                                    Text(name, style: TextStyle(fontWeight: FontWeight.w600, color: textCol)),
                                                    if (latinName.isNotEmpty)
                                                      Text(latinName, style: TextStyle(fontSize: 11, color: subTextCol)),
                                                  ],
                                                ),
                                              ],
                                            ),
                                          ),
                                          DataCell(
                                            Container(
                                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                              decoration: BoxDecoration(
                                                color: isFemale
                                                    ? Colors.pink.withValues(alpha: 0.12)
                                                    : const Color(0xFF0284C7).withValues(alpha: 0.12),
                                                borderRadius: BorderRadius.circular(6),
                                              ),
                                              child: Text(
                                                gender.toString(),
                                                style: TextStyle(
                                                  color: isFemale ? Colors.pink : const Color(0xFF0284C7),
                                                  fontWeight: FontWeight.bold,
                                                  fontSize: 12,
                                                ),
                                              ),
                                            ),
                                          ),
                                          DataCell(Text(dob.toString())),
                                          DataCell(Text(email)),
                                          DataCell(Text(dept)),
                                          DataCell(
                                            Column(
                                              mainAxisAlignment: MainAxisAlignment.center,
                                              crossAxisAlignment: CrossAxisAlignment.start,
                                              children: [
                                                Text(
                                                  yearLevel != null ? 'ឆ្នាំទី $yearLevel' : 'មិនទាន់កំណត់ឆ្នាំទី',
                                                  style: TextStyle(
                                                    fontWeight: FontWeight.bold,
                                                    fontSize: 12,
                                                    color: yearLevel != null ? AppColors.primary : const Color(0xFFD97706),
                                                  ),
                                                ),
                                                if (generation.isNotEmpty || intakeYear.isNotEmpty)
                                                  Text(
                                                    [
                                                      if (generation.isNotEmpty) generation,
                                                      if (intakeYear.isNotEmpty) 'ចាប់ពី $intakeYear',
                                                    ].join(' · '),
                                                    style: TextStyle(fontSize: 11, color: subTextCol),
                                                  ),
                                                if (ClassService.normalizeShift(stu['shift']?.toString()) != null)
                                                  Text(
                                                    ClassService.shiftLabel(stu['shift']?.toString()),
                                                    style: const TextStyle(
                                                      fontSize: 10.5,
                                                      fontWeight: FontWeight.w600,
                                                      color: Color(0xFF0284C7),
                                                    ),
                                                  ),
                                              ],
                                            ),
                                          ),
                                          DataCell(
                                            Container(
                                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                              decoration: BoxDecoration(
                                                color: (status == 'graduated'
                                                        ? const Color(0xFF0284C7)
                                                        : status == 'inactive'
                                                            ? const Color(0xFFDC2626)
                                                            : const Color(0xFF16A34A))
                                                    .withValues(alpha: 0.14),
                                                borderRadius: BorderRadius.circular(6),
                                              ),
                                              child: Text(
                                                status == 'graduated'
                                                    ? AppLanguage.tr('រៀនចប់', 'Graduated')
                                                    : status == 'inactive'
                                                        ? AppLanguage.tr('ឈប់រៀន', 'Inactive')
                                                        : AppLanguage.tr('កំពុងរៀន', 'Active'),
                                                style: TextStyle(
                                                  fontSize: 11,
                                                  fontWeight: FontWeight.bold,
                                                  color: status == 'graduated'
                                                      ? const Color(0xFF0284C7)
                                                      : status == 'inactive'
                                                          ? const Color(0xFFDC2626)
                                                          : const Color(0xFF16A34A),
                                                ),
                                              ),
                                            ),
                                          ),
                                          DataCell(Text(phone)),
                                          DataCell(
                                            Padding(
                                              padding: const EdgeInsets.only(right: 12),
                                              child: Row(
                                                mainAxisSize: MainAxisSize.min,
                                                children: [
                                                  IconButton(
                                                    tooltip: AppLanguage.tr('កែសម្រួលគណនីសិស្ស', 'Edit Student'),
                                                    icon: const Icon(Icons.edit_outlined, size: 18, color: AppColors.primary),
                                                    onPressed: () => _openEditStudentDialog(stu),
                                                  ),
                                                  IconButton(
                                                    tooltip: AppLanguage.tr('Reset Device ID (ដូរទូរស័ព្ទថ្មី)', 'Reset Device ID'),
                                                    icon: const Icon(Icons.phonelink_erase_rounded, size: 18, color: Color(0xFFF59E0B)),
                                                    onPressed: () => _confirmResetDevice(stu),
                                                  ),
                                                  IconButton(
                                                    tooltip: AppLanguage.tr('លុបគណនីសិស្ស', 'Delete Student'),
                                                    icon: const Icon(Icons.delete_outline, size: 18, color: AppColors.error),
                                                    onPressed: () => _confirmDeleteStudent(stu),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ),
                                        ],
                                      );
                                    }).toList(),
                                  ),
                                ),
                              ),
                            ),
                          );
                        },
                      ),
                      const Divider(height: 1),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
                        decoration: BoxDecoration(
                          color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                          borderRadius: const BorderRadius.vertical(bottom: Radius.circular(15)),
                        ),
                        child: Wrap(
                          alignment: WrapAlignment.end,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          spacing: 16,
                          runSpacing: 8,
                          children: [
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                  AppLanguage.tr('បង្ហាញក្នុង ១ ទំព័រ៖', 'Rows per page:'),
                                  style: TextStyle(fontSize: 13, color: subTextCol),
                                ),
                                const SizedBox(width: 8),
                                DropdownButton<int>(
                                  value: _perPage,
                                  underline: const SizedBox.shrink(),
                                  borderRadius: BorderRadius.circular(10),
                                  items: const [10, 30, 50, 100]
                                      .map((n) => DropdownMenuItem<int>(value: n, child: Text('$n')))
                                      .toList(),
                                  onChanged: _isPageLoading
                                      ? null
                                      : (val) {
                                          if (val != null && val != _perPage) {
                                            setState(() => _perPage = val);
                                            _loadStudents(page: 1);
                                          }
                                        },
                                ),
                              ],
                            ),
                            Text(
                              _totalCount == 0
                                  ? '0–0 ${AppLanguage.tr('នៃ', 'of')} 0'
                                  : '$_fromItem–$_toItem ${AppLanguage.tr('នៃ', 'of')} $_totalCount',
                              style: TextStyle(fontSize: 13, fontWeight: FontWeight.w500, color: textCol),
                            ),
                            Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                IconButton(
                                  tooltip: AppLanguage.tr('ទំព័រដំបូង', 'First page'),
                                  icon: const Icon(Icons.first_page_rounded),
                                  onPressed: (_currentPage > 1 && !_isPageLoading) ? () => _loadStudents(page: 1) : null,
                                ),
                                IconButton(
                                  tooltip: AppLanguage.tr('ទំព័រមុន', 'Previous page'),
                                  icon: const Icon(Icons.chevron_left_rounded),
                                  onPressed: (_currentPage > 1 && !_isPageLoading) ? () => _loadStudents(page: _currentPage - 1) : null,
                                ),
                                IconButton(
                                  tooltip: AppLanguage.tr('ទំព័របន្ទាប់', 'Next page'),
                                  icon: const Icon(Icons.chevron_right_rounded),
                                  onPressed: (_currentPage < _lastPage && !_isPageLoading) ? () => _loadStudents(page: _currentPage + 1) : null,
                                ),
                                IconButton(
                                  tooltip: AppLanguage.tr('ទំព័រចុងក្រោយ', 'Last page'),
                                  icon: const Icon(Icons.last_page_rounded),
                                  onPressed: (_currentPage < _lastPage && !_isPageLoading) ? () => _loadStudents(page: _lastPage) : null,
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}
