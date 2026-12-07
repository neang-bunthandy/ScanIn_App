// Student enrollment and status statistics report screen.
import 'dart:math' as math;
import 'package:excel/excel.dart' hide Border;
import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../core/app_colors.dart';
import '../core/app_language.dart';
import '../core/app_routes.dart';
import '../services/auth_service.dart';
import '../services/class_service.dart';
import '../utils/web_export_helper.dart';
import 'admin_scaffold.dart';

class AdminStudentStatsScreen extends StatefulWidget {
  const AdminStudentStatsScreen({super.key});

  @override
  State<AdminStudentStatsScreen> createState() => _AdminStudentStatsScreenState();
}

class _AdminStudentStatsScreenState extends State<AdminStudentStatsScreen> {
  Map<String, dynamic>? _stats;
  bool _isLoading = true;
  bool _accessDenied = false;

  String? _selectedFromYear;
  String? _selectedToYear;
  String? _selectedGeneration;
  String? _selectedDepartment;
  String? _selectedStatus;
  String _chartGroupBy = 'department';
  int? _yearPage;
  ScrollController? _tableHorizontalScrollCtrl;

  int get _currentYearPage => _yearPage ?? 1;

  ScrollController get _horizontalScrollCtrl {
    _tableHorizontalScrollCtrl ??= ScrollController();
    return _tableHorizontalScrollCtrl!;
  }

  @override
  void dispose() {
    _tableHorizontalScrollCtrl?.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _loadStats();
  }

  Future<void> _loadStats() async {
    setState(() => _isLoading = true);
    final user = AuthService.cachedUser ?? await AuthService.getCurrentUser();
    if (user?.role == 'lecturer') {
      if (mounted) {
        setState(() {
          _accessDenied = true;
          _isLoading = false;
        });
      }
      return;
    }

    final data = await ClassService.getAdminStudentStats(
      fromYear: _selectedFromYear,
      toYear: _selectedToYear,
      generation: _selectedGeneration,
      department: _selectedDepartment,
      status: _selectedStatus,
      yearPage: _currentYearPage,
      yearsPerPage: 5,
    );

    if (mounted) {
      setState(() {
        _stats = data;
        _isLoading = false;
      });
    }
  }

  void _copyCsvReport() {
    if (_stats == null) return;
    final byYear = (_stats!['by_intake_year'] as List? ?? []);
    final depts = List<String>.from(_stats!['departments'] as List? ?? []);

    final header = [
      'Intake Year',
      'Generations',
      'Total',
      'Active',
      'Graduated',
      'Inactive',
      'Male',
      'Female',
      ...depts,
    ].join(',');

    final rows = byYear.map((raw) {
      final r = Map<String, dynamic>.from(raw as Map);
      final gens = (r['generations'] as List? ?? []).join(' / ');
      final deptMap = Map<String, dynamic>.from(r['departments'] as Map? ?? {});
      final deptCounts = depts.map((d) => '${deptMap[d] ?? 0}');
      return [
        '"${r['intake_year']}"',
        '"$gens"',
        '${r['total'] ?? 0}',
        '${r['active'] ?? 0}',
        '${r['graduated'] ?? 0}',
        '${r['inactive'] ?? 0}',
        '${r['male'] ?? 0}',
        '${r['female'] ?? 0}',
        ...deptCounts,
      ].join(',');
    });

    final csv = [header, ...rows].join('\n');
    Clipboard.setData(ClipboardData(text: csv));
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(AppLanguage.tr(
          'បានចម្លងរបាយការណ៍ CSV រួចរាល់! អាច Paste ចូល Excel បាន។',
          'CSV report copied to clipboard!',
        )),
        backgroundColor: AppColors.success,
      ),
    );
  }

  void _exportExcelFile() {
    if (_stats == null) return;
    final byYear = (_stats!['by_intake_year'] as List? ?? []);
    final byDept = (_stats!['by_department'] as List? ?? []);
    final byGen = (_stats!['by_generation'] as List? ?? []);
    final depts = List<String>.from(_stats!['departments'] as List? ?? []);
    if (byYear.isEmpty) return;

    final excel = Excel.createExcel();
    final defaultSheet = excel.getDefaultSheet() ?? 'Sheet1';

    final yearSheet = excel[defaultSheet];
    yearSheet.appendRow([
      TextCellValue('ឆ្នាំចូលរៀន (Intake Year)'),
      TextCellValue('ជំនាន់ (Generations)'),
      TextCellValue('សរុបរួម (Total)'),
      TextCellValue('កំពុងរៀន (Active)'),
      TextCellValue('រៀនចប់ (Graduated)'),
      TextCellValue('ឈប់ (Inactive)'),
      TextCellValue('ប្រុស (Male)'),
      TextCellValue('ស្រី (Female)'),
      ...depts.map((d) => TextCellValue(d)),
    ]);

    for (final raw in byYear) {
      final r = Map<String, dynamic>.from(raw as Map);
      final gens = (r['generations'] as List? ?? []).join(', ');
      final deptMap = Map<String, dynamic>.from(r['departments'] as Map? ?? {});
      yearSheet.appendRow([
        TextCellValue('${r['intake_year'] ?? '-'}'),
        TextCellValue(gens.isEmpty ? '-' : gens),
        IntCellValue((r['total'] as num?)?.toInt() ?? 0),
        IntCellValue((r['active'] as num?)?.toInt() ?? 0),
        IntCellValue((r['graduated'] as num?)?.toInt() ?? 0),
        IntCellValue((r['inactive'] as num?)?.toInt() ?? 0),
        IntCellValue((r['male'] as num?)?.toInt() ?? 0),
        IntCellValue((r['female'] as num?)?.toInt() ?? 0),
        ...depts.map((d) => IntCellValue((deptMap[d] as num?)?.toInt() ?? 0)),
      ]);
    }

    final deptSheet = excel['By Department'];
    deptSheet.appendRow([
      TextCellValue('ជំនាញ / ដេប៉ាតឺម៉ង់'),
      TextCellValue('សរុបរួម'),
      TextCellValue('កំពុងរៀន'),
      TextCellValue('រៀនចប់'),
      TextCellValue('ឈប់'),
      TextCellValue('ប្រុស'),
      TextCellValue('ស្រី'),
    ]);
    for (final raw in byDept) {
      final d = Map<String, dynamic>.from(raw as Map);
      deptSheet.appendRow([
        TextCellValue('${d['department'] ?? '-'}'),
        IntCellValue((d['total'] as num?)?.toInt() ?? 0),
        IntCellValue((d['active'] as num?)?.toInt() ?? 0),
        IntCellValue((d['graduated'] as num?)?.toInt() ?? 0),
        IntCellValue((d['inactive'] as num?)?.toInt() ?? 0),
        IntCellValue((d['male'] as num?)?.toInt() ?? 0),
        IntCellValue((d['female'] as num?)?.toInt() ?? 0),
      ]);
    }

    final genSheet = excel['By Generation'];
    genSheet.appendRow([
      TextCellValue('ជំនាន់'),
      TextCellValue('សរុបរួម'),
      TextCellValue('កំពុងរៀន'),
      TextCellValue('រៀនចប់'),
      TextCellValue('ឈប់'),
      TextCellValue('ប្រុស'),
      TextCellValue('ស្រី'),
    ]);
    for (final raw in byGen) {
      final g = Map<String, dynamic>.from(raw as Map);
      genSheet.appendRow([
        TextCellValue('${g['generation'] ?? '-'}'),
        IntCellValue((g['total'] as num?)?.toInt() ?? 0),
        IntCellValue((g['active'] as num?)?.toInt() ?? 0),
        IntCellValue((g['graduated'] as num?)?.toInt() ?? 0),
        IntCellValue((g['inactive'] as num?)?.toInt() ?? 0),
        IntCellValue((g['male'] as num?)?.toInt() ?? 0),
        IntCellValue((g['female'] as num?)?.toInt() ?? 0),
      ]);
    }

    final savedBytes = excel.encode();
    if (savedBytes != null) {
      final today = DateTime.now().toIso8601String().split('T').first;
      final filename = 'student_statistics_$today.xlsx';
      downloadBytesFile(
        bytes: Uint8List.fromList(savedBytes),
        filename: filename,
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      );
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AppLanguage.tr(
            'បានទាញយកឯកសារ Excel ($filename) រួចរាល់!',
            'Downloaded Excel ($filename) successfully!',
          )),
          backgroundColor: AppColors.success,
        ),
      );
    }
  }

  String _escapeHtml(String value) {
    return value
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
  }

  void _exportPdfPrint() {
    if (_stats == null) return;
    final summary = Map<String, dynamic>.from((_stats!['summary'] as Map?) ?? {});
    final byYear = (_stats!['by_intake_year'] as List? ?? []);
    final byDept = (_stats!['by_department'] as List? ?? []);
    final depts = List<String>.from(_stats!['departments'] as List? ?? []);
    if (byYear.isEmpty) return;

    final today = DateTime.now().toIso8601String().split('T').first;
    final filterParts = <String>[
      if (_selectedFromYear != null) 'ចាប់ពីឆ្នាំ: $_selectedFromYear',
      if (_selectedToYear != null) 'ដល់ឆ្នាំ: $_selectedToYear',
      if (_selectedGeneration != null) 'ជំនាន់: $_selectedGeneration',
      if (_selectedDepartment != null) 'ជំនាញ: $_selectedDepartment',
      if (_selectedStatus != null) 'ស្ថានភាព: ${ClassService.studentStatusLabel(_selectedStatus)}',
    ];
    final filterText = filterParts.isEmpty ? 'គ្រប់ទិន្នន័យ (តាមទំព័រ ៥ ឆ្នាំ)' : filterParts.join(' • ');

    final deptHeaders = depts.map((d) => '<th>${_escapeHtml(d)}</th>').join('');
    final yearRowsHtml = byYear.map((raw) {
      final r = Map<String, dynamic>.from(raw as Map);
      final gens = (r['generations'] as List? ?? []).join(', ');
      final deptMap = Map<String, dynamic>.from(r['departments'] as Map? ?? {});
      final deptCells = depts.map((d) => '<td style="text-align:center;">${deptMap[d] ?? 0}</td>').join('');
      return '''
        <tr>
          <td style="text-align:center;"><strong>${_escapeHtml('${r['intake_year'] ?? '-'}')}</strong></td>
          <td>${_escapeHtml(gens.isEmpty ? '-' : gens)}</td>
          <td style="text-align:center;"><strong>${r['total'] ?? 0}</strong></td>
          <td style="text-align:center;color:#16a34a;">${r['active'] ?? 0}</td>
          <td style="text-align:center;color:#0284c7;">${r['graduated'] ?? 0}</td>
          <td style="text-align:center;color:#d97706;">${r['inactive'] ?? 0}</td>
          <td style="text-align:center;">${r['male'] ?? 0} / ${r['female'] ?? 0}</td>
          $deptCells
        </tr>
      ''';
    }).join('\n');

    final deptRowsHtml = byDept.map((raw) {
      final d = Map<String, dynamic>.from(raw as Map);
      return '''
        <tr>
          <td><strong>${_escapeHtml('${d['department'] ?? '-'}')}</strong></td>
          <td style="text-align:center;"><strong>${d['total'] ?? 0}</strong></td>
          <td style="text-align:center;color:#16a34a;">${d['active'] ?? 0}</td>
          <td style="text-align:center;color:#0284c7;">${d['graduated'] ?? 0}</td>
          <td style="text-align:center;color:#d97706;">${d['inactive'] ?? 0}</td>
          <td style="text-align:center;">${d['male'] ?? 0} / ${d['female'] ?? 0}</td>
        </tr>
      ''';
    }).join('\n');

    final html = '''
<!DOCTYPE html>
<html lang="km">
<head>
  <meta charset="UTF-8">
  <title>របាយការណ៍ស្ថិតិនិស្សិត - $today</title>
  <style>
    @page { size: A4 landscape; margin: 14mm; }
    body {
      font-family: "Khmer OS Siemreap", "Noto Sans Khmer", "Battambang", Arial, sans-serif;
      color: #1e293b;
      margin: 0;
      padding: 16px;
      font-size: 11.5px;
    }
    .header {
      text-align: center;
      border-bottom: 2px solid #16a34a;
      padding-bottom: 10px;
      margin-bottom: 14px;
    }
    .header h1 { margin: 0 0 4px; font-size: 17px; color: #0f172a; }
    .header p { margin: 0; color: #64748b; font-size: 11.5px; }
    .summary { display: flex; gap: 10px; margin-bottom: 14px; }
    .sum-box {
      flex: 1;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      padding: 8px;
      text-align: center;
      background: #f8fafc;
    }
    .sum-box .num { font-size: 16px; font-weight: bold; }
    .sum-box .lbl { font-size: 11px; color: #475569; }
    h3 { margin: 14px 0 6px; font-size: 13px; color: #0f172a; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    th, td { border: 1px solid #cbd5e1; padding: 6px 8px; }
    th { background: #f1f5f9; font-weight: bold; text-align: center; }
    .signatures {
      display: flex;
      justify-content: space-between;
      margin-top: 28px;
      padding: 0 36px;
    }
    .sig-box { text-align: center; }
  </style>
</head>
<body>
  <div class="header">
    <h1>របាយការណ៍ស្ថិតិនិស្សិតតាមឆ្នាំចូលរៀន និងជំនាញ</h1>
    <p>លក្ខខណ្ឌច្រោះ៖ ${_escapeHtml(filterText)} • កាលបរិច្ឆេទបោះពុម្ព៖ $today</p>
  </div>
  <div class="summary">
    <div class="sum-box"><div class="num">${summary['total_students'] ?? 0}</div><div class="lbl">សរុប (ប្រុស ${summary['male_count'] ?? 0} / ស្រី ${summary['female_count'] ?? 0})</div></div>
    <div class="sum-box"><div class="num" style="color:#16a34a;">${summary['active_count'] ?? 0}</div><div class="lbl">កំពុងសិក្សា (Active)</div></div>
    <div class="sum-box"><div class="num" style="color:#0284c7;">${summary['graduated_count'] ?? 0}</div><div class="lbl">រៀនចប់ (Graduated)</div></div>
    <div class="sum-box"><div class="num" style="color:#d97706;">${summary['inactive_count'] ?? 0}</div><div class="lbl">ឈប់ / ផ្អាក (Inactive)</div></div>
  </div>
  <h3>១. តារាងសរុបតាមឆ្នាំចូលរៀន និងគ្រប់ជំនាញ</h3>
  <table>
    <thead>
      <tr>
        <th>ឆ្នាំចូលរៀន</th>
        <th>ជំនាន់</th>
        <th>សរុប</th>
        <th>កំពុងរៀន</th>
        <th>រៀនចប់</th>
        <th>ឈប់</th>
        <th>ប្រុស / ស្រី</th>
        $deptHeaders
      </tr>
    </thead>
    <tbody>$yearRowsHtml</tbody>
  </table>
  <h3>២. សង្ខេបតាមជំនាញ / ដេប៉ាតឺម៉ង់</h3>
  <table>
    <thead>
      <tr>
        <th>ជំនាញ / ដេប៉ាតឺម៉ង់</th>
        <th>សរុប</th>
        <th>កំពុងរៀន</th>
        <th>រៀនចប់</th>
        <th>ឈប់</th>
        <th>ប្រុស / ស្រី</th>
      </tr>
    </thead>
    <tbody>$deptRowsHtml</tbody>
  </table>
  <div class="signatures">
    <div class="sig-box"><p><strong>អ្នករៀបចំរបាយការណ៍</strong></p><br><br><p>...........................................</p></div>
    <div class="sig-box"><p><strong>ការិយាល័យសិក្សា / នាយកដ្ឋាន</strong></p><br><br><p>...........................................</p></div>
  </div>
</body>
</html>
''';
    printHtmlReport(html);
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final cardBg = isDark ? const Color(0xFF1E293B) : Colors.white;
    final borderCol = isDark ? const Color(0xFF334155) : const Color(0xFFE2E8F0);
    final textCol = isDark ? Colors.white : AppColors.textPrimary;
    final subTextCol = isDark ? const Color(0xFF94A3B8) : AppColors.textSecondary;

    if (_accessDenied) {
      return AdminScaffold(
        title: AppLanguage.tr('ស្ថិតិនិស្សិត & ប្រវត្តិតាមឆ្នាំ', 'Student Yearly Statistics'),
        currentRoute: AppRoutes.studentStats,
        body: Center(
          child: Text(
            AppLanguage.tr(
              'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចមើលរបាយការណ៍នេះបាន។',
              'Only Administrators can access this report.',
            ),
            style: TextStyle(color: subTextCol, fontSize: 16),
          ),
        ),
      );
    }

    final summary = Map<String, dynamic>.from((_stats?['summary'] as Map?) ?? {});
    final byYear = List<Map<String, dynamic>>.from(
      (_stats?['by_intake_year'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)),
    );
    final byDept = List<Map<String, dynamic>>.from(
      (_stats?['by_department'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)),
    );
    final byGen = List<Map<String, dynamic>>.from(
      (_stats?['by_generation'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)),
    );
    final pivotDepts = List<String>.from(_stats?['departments'] as List? ?? []);

    final filters = Map<String, dynamic>.from((_stats?['filters'] as Map?) ?? {});
    final yearPagination = Map<String, dynamic>.from((_stats?['year_pagination'] as Map?) ?? {});
    final int currentYearPage = (yearPagination['current_page'] as num?)?.toInt() ?? 1;
    final int lastYearPage = (yearPagination['last_page'] as num?)?.toInt() ?? 1;
    final int totalYears = (yearPagination['total_years'] as num?)?.toInt() ?? byYear.length;
    final String? pageFromYear = yearPagination['from_year']?.toString();
    final String? pageToYear = yearPagination['to_year']?.toString();
    final yearOptions = List<String>.from(filters['intake_years'] as List? ?? []);
    final deptOptions = List<String>.from(filters['departments'] as List? ?? []);
    final genOptions = List<String>.from(filters['generations'] as List? ?? []);

    return AdminScaffold(
      title: AppLanguage.tr(
        'ស្ថិតិនិស្សិត & ប្រវត្តិតាមឆ្នាំ',
        'Student Yearly & Historical Statistics',
      ),
      currentRoute: AppRoutes.studentStats,
      body: _isLoading
          ? const Center(child: CircularProgressIndicator(color: AppColors.primary))
          : RefreshIndicator(
              onRefresh: _loadStats,
              child: ListView(
                padding: EdgeInsets.all(MediaQuery.of(context).size.width < 768 ? 16 : 28),
                children: [

                  Container(
                    padding: const EdgeInsets.all(18),
                    decoration: BoxDecoration(
                      color: cardBg,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: borderCol),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    AppLanguage.tr(
                                      'ប្រវត្តិទិន្នន័យនិស្សិតគ្រប់ឆ្នាំចូលរៀន និងគ្រប់ជំនាញ (រក្សាទុកអចិន្ត្រៃយ៍)',
                                      'All-Time Student Enrollment & Historical Records Across All Departments',
                                    ),
                                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: textCol),
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    AppLanguage.tr(
                                      'រាប់បញ្ចូលទាំងសិស្សកំពុងរៀន សិស្សរៀនចប់ និងសិស្សឈប់រៀន ដើម្បីធានាមិនបាត់បង់ទិន្នន័យប្រវត្តិសាស្ត្រតាមឆ្នាំ',
                                      'Includes Active, Graduated, and Inactive students so historical intake numbers stay intact',
                                    ),
                                    style: TextStyle(fontSize: 12, color: subTextCol),
                                  ),
                                ],
                              ),
                            ),
                            const SizedBox(width: 12),
                            Wrap(
                              spacing: 8,
                              runSpacing: 8,
                              children: [
                                OutlinedButton.icon(
                                  icon: const Icon(Icons.table_view_rounded, size: 16),
                                  label: Text(AppLanguage.tr('Export Excel', 'Export Excel')),
                                  style: OutlinedButton.styleFrom(
                                    foregroundColor: const Color(0xFF10B981),
                                    side: const BorderSide(color: Color(0xFF10B981)),
                                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                                  ),
                                  onPressed: byYear.isEmpty ? null : _exportExcelFile,
                                ),
                                OutlinedButton.icon(
                                  icon: const Icon(Icons.picture_as_pdf_rounded, size: 16),
                                  label: Text(AppLanguage.tr('Print / PDF', 'Print / PDF')),
                                  style: OutlinedButton.styleFrom(
                                    foregroundColor: AppColors.primary,
                                    side: const BorderSide(color: AppColors.primary),
                                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                                  ),
                                  onPressed: byYear.isEmpty ? null : _exportPdfPrint,
                                ),
                                OutlinedButton.icon(
                                  icon: const Icon(Icons.copy_all_rounded, size: 16),
                                  label: Text(AppLanguage.tr('ចម្លង CSV', 'Copy CSV')),
                                  style: OutlinedButton.styleFrom(
                                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                                  ),
                                  onPressed: byYear.isEmpty ? null : _copyCsvReport,
                                ),
                                IconButton(
                                  tooltip: 'Refresh',
                                  icon: const Icon(Icons.refresh_rounded),
                                  onPressed: _loadStats,
                                ),
                              ],
                            ),
                          ],
                        ),
                        const SizedBox(height: 14),
                        Wrap(
                          spacing: 12,
                          runSpacing: 10,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          children: [
                            SizedBox(
                              width: 155,
                              child: DropdownButtonFormField<String?>(
                                isExpanded: true,
                                initialValue: yearOptions.contains(_selectedFromYear) ? _selectedFromYear : null,
                                decoration: InputDecoration(
                                  labelText: AppLanguage.tr('ចាប់ពីឆ្នាំ', 'From Year'),
                                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                ),
                                items: [
                                  DropdownMenuItem<String?>(
                                    value: null,
                                    child: Text(AppLanguage.tr('គ្រប់ឆ្នាំ', 'All')),
                                  ),
                                  ...yearOptions.reversed.map(
                                    (y) => DropdownMenuItem<String?>(value: y, child: Text(y)),
                                  ),
                                ],
                                onChanged: (val) {
                                  setState(() {
                                    _selectedFromYear = val;
                                    _yearPage = 1;
                                    if (val != null && _selectedToYear != null && val.compareTo(_selectedToYear!) > 0) {
                                      _selectedToYear = val;
                                    }
                                  });
                                  _loadStats();
                                },
                              ),
                            ),
                            SizedBox(
                              width: 155,
                              child: DropdownButtonFormField<String?>(
                                isExpanded: true,
                                initialValue: yearOptions.contains(_selectedToYear) ? _selectedToYear : null,
                                decoration: InputDecoration(
                                  labelText: AppLanguage.tr('ដល់ឆ្នាំ', 'To Year'),
                                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                ),
                                items: [
                                  DropdownMenuItem<String?>(
                                    value: null,
                                    child: Text(AppLanguage.tr('គ្រប់ឆ្នាំ', 'All')),
                                  ),
                                  ...yearOptions.map(
                                    (y) => DropdownMenuItem<String?>(value: y, child: Text(y)),
                                  ),
                                ],
                                onChanged: (val) {
                                  setState(() {
                                    _selectedToYear = val;
                                    _yearPage = 1;
                                    if (val != null && _selectedFromYear != null && _selectedFromYear!.compareTo(val) > 0) {
                                      _selectedFromYear = val;
                                    }
                                  });
                                  _loadStats();
                                },
                              ),
                            ),
                            SizedBox(
                              width: 210,
                              child: DropdownButtonFormField<String?>(
                                isExpanded: true,
                                initialValue: genOptions.contains(_selectedGeneration) ? _selectedGeneration : null,
                                decoration: InputDecoration(
                                  labelText: AppLanguage.tr('ជំនាន់', 'Generation'),
                                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                ),
                                items: [
                                  DropdownMenuItem<String?>(
                                    value: null,
                                    child: Text(AppLanguage.tr('គ្រប់ជំនាន់', 'All Generations')),
                                  ),
                                  ...genOptions.map(
                                    (g) => DropdownMenuItem<String?>(value: g, child: Text(g, overflow: TextOverflow.ellipsis)),
                                  ),
                                ],
                                onChanged: (val) {
                                  setState(() {
                                    _selectedGeneration = val;
                                    _yearPage = 1;
                                  });
                                  _loadStats();
                                },
                              ),
                            ),
                            SizedBox(
                              width: 220,
                              child: DropdownButtonFormField<String?>(
                                isExpanded: true,
                                initialValue: deptOptions.contains(_selectedDepartment) ? _selectedDepartment : null,
                                decoration: InputDecoration(
                                  labelText: AppLanguage.tr('ជំនាញ / ដេប៉ាតឺម៉ង់', 'Department'),
                                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                ),
                                items: [
                                  DropdownMenuItem<String?>(
                                    value: null,
                                    child: Text(AppLanguage.tr('គ្រប់ជំនាញ', 'All Departments')),
                                  ),
                                  ...deptOptions.map(
                                    (d) => DropdownMenuItem<String?>(value: d, child: Text(d, overflow: TextOverflow.ellipsis)),
                                  ),
                                ],
                                onChanged: (val) {
                                  setState(() {
                                    _selectedDepartment = val;
                                    _yearPage = 1;
                                  });
                                  _loadStats();
                                },
                              ),
                            ),
                            SizedBox(
                              width: 190,
                              child: DropdownButtonFormField<String?>(
                                isExpanded: true,
                                initialValue: _selectedStatus,
                                decoration: InputDecoration(
                                  labelText: AppLanguage.tr('ស្ថានភាព', 'Status'),
                                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                                  contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                ),
                                items: [
                                  DropdownMenuItem<String?>(
                                    value: null,
                                    child: Text(AppLanguage.tr('ទាំងអស់ (All)', 'All Statuses')),
                                  ),
                                  ...ClassService.presetStatuses.map(
                                    (s) => DropdownMenuItem<String?>(
                                      value: s,
                                      child: Text(ClassService.studentStatusLabel(s), overflow: TextOverflow.ellipsis),
                                    ),
                                  ),
                                ],
                                onChanged: (val) {
                                  setState(() {
                                    _selectedStatus = val;
                                    _yearPage = 1;
                                  });
                                  _loadStats();
                                },
                              ),
                            ),
                            if (_selectedFromYear != null ||
                                _selectedToYear != null ||
                                _selectedGeneration != null ||
                                _selectedDepartment != null ||
                                _selectedStatus != null)
                              TextButton.icon(
                                icon: const Icon(Icons.clear_rounded, size: 16),
                                label: Text(AppLanguage.tr('សម្អាត', 'Clear')),
                                onPressed: () {
                                  setState(() {
                                    _selectedFromYear = null;
                                    _selectedToYear = null;
                                    _selectedGeneration = null;
                                    _selectedDepartment = null;
                                    _selectedStatus = null;
                                    _yearPage = 1;
                                  });
                                  _loadStats();
                                },
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 20),

                  LayoutBuilder(
                    builder: (context, constraints) {
                      final cols = constraints.maxWidth > 900 ? 4 : (constraints.maxWidth > 550 ? 2 : 1);
                      final spacing = 14.0;
                      final cardWidth = (constraints.maxWidth - spacing * (cols - 1)) / cols;
                      return Wrap(
                        spacing: spacing,
                        runSpacing: spacing,
                        children: [
                          _buildKpiCard(
                            width: cardWidth,
                            title: AppLanguage.tr('និស្សិតរក្សាទុកសរុប', 'Total Historical Students'),
                            value: '${summary['total_students'] ?? 0}',
                            subtitle: AppLanguage.tr(
                              'ប្រុស ${summary['male_count'] ?? 0} · ស្រី ${summary['female_count'] ?? 0}',
                              'Male ${summary['male_count'] ?? 0} · Female ${summary['female_count'] ?? 0}',
                            ),
                            icon: Icons.groups_rounded,
                            color: AppColors.primary,
                            cardBg: cardBg,
                            borderCol: borderCol,
                            textCol: textCol,
                            subTextCol: subTextCol,
                          ),
                          _buildKpiCard(
                            width: cardWidth,
                            title: AppLanguage.tr('កំពុងសិក្សា (Active)', 'Currently Studying'),
                            value: '${summary['active_count'] ?? 0}',
                            subtitle: AppLanguage.tr('អាចស្កេនកត់វត្តមាន', 'Active in classes'),
                            icon: Icons.school_rounded,
                            color: const Color(0xFF16A34A),
                            cardBg: cardBg,
                            borderCol: borderCol,
                            textCol: textCol,
                            subTextCol: subTextCol,
                          ),
                          _buildKpiCard(
                            width: cardWidth,
                            title: AppLanguage.tr('រៀនចប់ (Graduated)', 'Graduated Students'),
                            value: '${summary['graduated_count'] ?? 0}',
                            subtitle: AppLanguage.tr('ទិន្នន័យរក្សាទុកអចិន្ត្រៃយ៍', 'Archived alumni records'),
                            icon: Icons.workspace_premium_rounded,
                            color: const Color(0xFF0284C7),
                            cardBg: cardBg,
                            borderCol: borderCol,
                            textCol: textCol,
                            subTextCol: subTextCol,
                          ),
                          _buildKpiCard(
                            width: cardWidth,
                            title: AppLanguage.tr('ឈប់ / ផ្អាក (Inactive)', 'Inactive / Dropped'),
                            value: '${summary['inactive_count'] ?? 0}',
                            subtitle: AppLanguage.tr(
                              '${summary['departments_count'] ?? 0} ជំនាញ · ${summary['intake_years_count'] ?? 0} ឆ្នាំ',
                              '${summary['departments_count'] ?? 0} Depts · ${summary['intake_years_count'] ?? 0} Years',
                            ),
                            icon: Icons.pause_circle_outline_rounded,
                            color: const Color(0xFFD97706),
                            cardBg: cardBg,
                            borderCol: borderCol,
                            textCol: textCol,
                            subTextCol: subTextCol,
                          ),
                        ],
                      );
                    },
                  ),
                  const SizedBox(height: 22),

                  _buildChartsSection(
                    summary: summary,
                    byDept: byDept,
                    byYear: byYear,
                    byGen: byGen,
                    cardBg: cardBg,
                    borderCol: borderCol,
                    textCol: textCol,
                    subTextCol: subTextCol,
                  ),
                  const SizedBox(height: 22),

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
                          padding: const EdgeInsets.all(18),
                          child: Text(
                            AppLanguage.tr(
                              'តារាងសរុបចំនួននិស្សិតតាមឆ្នាំចូលរៀន និងគ្រប់ជំនាញ',
                              'Student Enrollment Breakdown by Intake Year & Department',
                            ),
                            style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: textCol),
                          ),
                        ),
                        const Divider(height: 1),
                        if (byYear.isEmpty)
                          Padding(
                            padding: const EdgeInsets.all(32),
                            child: Center(
                              child: Text(
                                AppLanguage.tr('មិនទាន់មានទិន្នន័យនិស្សិតទេ', 'No student data available'),
                                style: TextStyle(color: subTextCol),
                              ),
                            ),
                          )
                        else
                          LayoutBuilder(
                            builder: (context, constraints) {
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
                                    padding: const EdgeInsets.only(bottom: 12),
                                    child: ConstrainedBox(
                                      constraints: BoxConstraints(minWidth: constraints.maxWidth),
                                      child: DataTable(
                                        headingRowColor: WidgetStateProperty.all(
                                          isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                                        ),
                                        columns: [
                                          DataColumn(label: Text(AppLanguage.tr('ឆ្នាំចូលរៀន', 'Intake Year'))),
                                          DataColumn(label: Text(AppLanguage.tr('ជំនាន់', 'Generations'))),
                                          DataColumn(label: Text(AppLanguage.tr('សរុបរួម', 'Total')), numeric: true),
                                          DataColumn(label: Text(AppLanguage.tr('កំពុងរៀន', 'Active')), numeric: true),
                                          DataColumn(label: Text(AppLanguage.tr('រៀនចប់', 'Graduated')), numeric: true),
                                          DataColumn(label: Text(AppLanguage.tr('ឈប់', 'Inactive')), numeric: true),
                                          DataColumn(label: Text(AppLanguage.tr('ប្រុស / ស្រី', 'M / F'))),
                                          ...pivotDepts.map((d) => DataColumn(label: Text(d), numeric: true)),
                                        ],
                                        rows: byYear.map((r) {
                                          final gens = (r['generations'] as List? ?? []).join(', ');
                                          final deptMap = Map<String, dynamic>.from(r['departments'] as Map? ?? {});
                                          return DataRow(
                                            cells: [
                                              DataCell(
                                                Container(
                                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                                  decoration: BoxDecoration(
                                                    color: AppColors.primary.withValues(alpha: 0.12),
                                                    borderRadius: BorderRadius.circular(6),
                                                  ),
                                                  child: Text(
                                                    '${r['intake_year']}',
                                                    style: const TextStyle(fontWeight: FontWeight.bold, color: AppColors.primary),
                                                  ),
                                                ),
                                              ),
                                              DataCell(Text(gens.isEmpty ? '-' : gens)),
                                              DataCell(Text('${r['total'] ?? 0}', style: TextStyle(fontWeight: FontWeight.bold, color: textCol))),
                                              DataCell(Text('${r['active'] ?? 0}', style: const TextStyle(color: Color(0xFF16A34A), fontWeight: FontWeight.w600))),
                                              DataCell(Text('${r['graduated'] ?? 0}', style: const TextStyle(color: Color(0xFF0284C7), fontWeight: FontWeight.w600))),
                                              DataCell(Text('${r['inactive'] ?? 0}', style: const TextStyle(color: Color(0xFFD97706), fontWeight: FontWeight.w600))),
                                              DataCell(Text('${r['male'] ?? 0} / ${r['female'] ?? 0}')),
                                              ...pivotDepts.map((d) {
                                                final count = deptMap[d] ?? 0;
                                                return DataCell(
                                                  Text(
                                                    '$count',
                                                    style: TextStyle(
                                                      fontWeight: (count as int) > 0 ? FontWeight.w600 : FontWeight.normal,
                                                      color: count > 0 ? textCol : subTextCol,
                                                    ),
                                                  ),
                                                );
                                              }),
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
                          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 10),
                          decoration: BoxDecoration(
                            color: isDark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC),
                            borderRadius: const BorderRadius.vertical(bottom: Radius.circular(15)),
                          ),
                          child: Wrap(
                            alignment: WrapAlignment.spaceBetween,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            spacing: 12,
                            runSpacing: 8,
                            children: [
                              Text(
                                pageFromYear != null && pageToYear != null
                                    ? AppLanguage.tr(
                                        'បង្ហាញម្តង ៥ ឆ្នាំ ($pageFromYear – $pageToYear) · សរុប $totalYears ឆ្នាំ',
                                        'Showing 5 years/page ($pageFromYear – $pageToYear) · Total $totalYears years',
                                      )
                                    : AppLanguage.tr('បង្ហាញម្តង ៥ ឆ្នាំ', '5 years per page'),
                                style: TextStyle(fontSize: 12.5, color: subTextCol),
                              ),
                              Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Text(
                                    AppLanguage.tr(
                                      'ទំព័រ $currentYearPage / $lastYearPage',
                                      'Page $currentYearPage of $lastYearPage',
                                    ),
                                    style: TextStyle(fontSize: 13, fontWeight: FontWeight.w500, color: textCol),
                                  ),
                                  const SizedBox(width: 8),
                                  IconButton(
                                    tooltip: AppLanguage.tr('ទំព័រដំបូង', 'First page'),
                                    icon: const Icon(Icons.first_page_rounded),
                                    onPressed: currentYearPage > 1
                                        ? () {
                                            setState(() => _yearPage = 1);
                                            _loadStats();
                                          }
                                        : null,
                                  ),
                                  IconButton(
                                    tooltip: AppLanguage.tr('ឆ្នាំថ្មីជាងមុន', 'Newer 5 years'),
                                    icon: const Icon(Icons.chevron_left_rounded),
                                    onPressed: currentYearPage > 1
                                        ? () {
                                            setState(() => _yearPage = currentYearPage - 1);
                                            _loadStats();
                                          }
                                        : null,
                                  ),
                                  IconButton(
                                    tooltip: AppLanguage.tr('៥ ឆ្នាំចាស់ជាងមុន', 'Older 5 years'),
                                    icon: const Icon(Icons.chevron_right_rounded),
                                    onPressed: currentYearPage < lastYearPage
                                        ? () {
                                            setState(() => _yearPage = currentYearPage + 1);
                                            _loadStats();
                                          }
                                        : null,
                                  ),
                                  IconButton(
                                    tooltip: AppLanguage.tr('ទំព័រចុងក្រោយ', 'Last page'),
                                    icon: const Icon(Icons.last_page_rounded),
                                    onPressed: currentYearPage < lastYearPage
                                        ? () {
                                            setState(() => _yearPage = lastYearPage);
                                            _loadStats();
                                          }
                                        : null,
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 22),

                  LayoutBuilder(
                    builder: (context, constraints) {
                      final isWide = constraints.maxWidth >= 900;
                      final deptCard = _buildBreakdownCard(
                        title: AppLanguage.tr('ស្ថិតិតាមជំនាញ / ដេប៉ាតឺម៉ង់', 'By Department'),
                        items: byDept,
                        labelKey: 'department',
                        cardBg: cardBg,
                        borderCol: borderCol,
                        textCol: textCol,
                        subTextCol: subTextCol,
                        isDark: isDark,
                      );
                      final genCard = _buildBreakdownCard(
                        title: AppLanguage.tr('ស្ថិតិតាមជំនាន់', 'By Generation'),
                        items: byGen,
                        labelKey: 'generation',
                        cardBg: cardBg,
                        borderCol: borderCol,
                        textCol: textCol,
                        subTextCol: subTextCol,
                        isDark: isDark,
                      );

                      if (isWide) {
                        return Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Expanded(child: deptCard),
                            const SizedBox(width: 18),
                            Expanded(child: genCard),
                          ],
                        );
                      }
                      return Column(
                        children: [
                          deptCard,
                          const SizedBox(height: 18),
                          genCard,
                        ],
                      );
                    },
                  ),
                ],
              ),
            ),
    );
  }

  Widget _buildChartsSection({
    required Map<String, dynamic> summary,
    required List<Map<String, dynamic>> byDept,
    required List<Map<String, dynamic>> byYear,
    required List<Map<String, dynamic>> byGen,
    required Color cardBg,
    required Color borderCol,
    required Color textCol,
    required Color subTextCol,
  }) {
    final int maleCount = (summary['male_count'] as num?)?.toInt() ?? 0;
    final int femaleCount = (summary['female_count'] as num?)?.toInt() ?? 0;
    final int totalStudents = (summary['total_students'] as num?)?.toInt() ?? 0;
    final int knownGender = maleCount + femaleCount;
    final int malePct = knownGender > 0 ? ((maleCount / knownGender) * 100).round() : 0;
    final int femalePct = knownGender > 0 ? (100 - malePct) : 0;

    List<Map<String, dynamic>> activeRows;
    String labelKey;
    if (_chartGroupBy == 'year') {
      activeRows = byYear;
      labelKey = 'intake_year';
    } else if (_chartGroupBy == 'generation') {
      activeRows = byGen;
      labelKey = 'generation';
    } else {
      activeRows = byDept;
      labelKey = 'department';
    }

    int maxRowTotal = 1;
    for (final r in activeRows) {
      final int t = (r['total'] as num?)?.toInt() ?? 0;
      if (t > maxRowTotal) {
        maxRowTotal = t;
      }
    }

    final donutCard = Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: cardBg,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: borderCol),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            AppLanguage.tr('សមាមាត្រសិស្ស ប្រុស / ស្រី', 'Male vs Female Ratio'),
            style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.bold, color: textCol),
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              SizedBox(
                width: 140,
                height: 140,
                child: CustomPaint(
                  painter: _GenderDonutPainter(
                    maleCount: maleCount,
                    femaleCount: femaleCount,
                  ),
                  child: Center(
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          '$totalStudents',
                          style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold, color: textCol),
                        ),
                        Text(
                          AppLanguage.tr('សរុប', 'Total'),
                          style: TextStyle(fontSize: 11.5, color: subTextCol),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 20),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _buildGenderLegendItem(
                      color: const Color(0xFF2563EB),
                      label: AppLanguage.tr('ប្រុស (Male)', 'Male'),
                      count: maleCount,
                      percent: malePct,
                      textCol: textCol,
                      subTextCol: subTextCol,
                    ),
                    const SizedBox(height: 12),
                    _buildGenderLegendItem(
                      color: const Color(0xFFEC4899),
                      label: AppLanguage.tr('ស្រី (Female)', 'Female'),
                      count: femaleCount,
                      percent: femalePct,
                      textCol: textCol,
                      subTextCol: subTextCol,
                    ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );

    final barCard = Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(
        color: cardBg,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: borderCol),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                AppLanguage.tr('ក្រាហ្វសិស្សប្រុស/ស្រី', 'Breakdown Chart'),
                style: TextStyle(fontSize: 15.5, fontWeight: FontWeight.bold, color: textCol),
              ),
              const SizedBox(width: 8),
              ChoiceChip(
                label: Text(AppLanguage.tr('តាមជំនាញ', 'Department')),
                selected: _chartGroupBy == 'department',
                selectedColor: AppColors.primary.withValues(alpha: 0.16),
                onSelected: (_) => setState(() => _chartGroupBy = 'department'),
              ),
              ChoiceChip(
                label: Text(AppLanguage.tr('តាមឆ្នាំ', 'Year')),
                selected: _chartGroupBy == 'year',
                selectedColor: AppColors.primary.withValues(alpha: 0.16),
                onSelected: (_) => setState(() => _chartGroupBy = 'year'),
              ),
              ChoiceChip(
                label: Text(AppLanguage.tr('តាមជំនាន់', 'Generation')),
                selected: _chartGroupBy == 'generation',
                selectedColor: AppColors.primary.withValues(alpha: 0.16),
                onSelected: (_) => setState(() => _chartGroupBy = 'generation'),
              ),
            ],
          ),
          const SizedBox(height: 14),
          if (activeRows.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 28),
              child: Center(
                child: Text(
                  AppLanguage.tr('មិនមានទិន្នន័យទេ', 'No data'),
                  style: TextStyle(color: subTextCol),
                ),
              ),
            )
          else
            Column(
              children: activeRows.map((row) {
                final String title = (row[labelKey] ?? '-').toString();
                final int m = ((row['male'] ?? row['male_count']) as num?)?.toInt() ?? 0;
                final int f = ((row['female'] ?? row['female_count']) as num?)?.toInt() ?? 0;
                final int total = (row['total'] as num?)?.toInt() ?? 0;
                final double ratio = total / maxRowTotal;
                final int known = m + f;
                final double maleShare = known > 0 ? m / known : 0.5;

                return Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              title,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: textCol),
                            ),
                          ),
                          const SizedBox(width: 8),
                          Text(
                            '${AppLanguage.tr('ប្រុស', 'M')}: $m  •  ${AppLanguage.tr('ស្រី', 'F')}: $f  (${AppLanguage.tr('សរុប', 'Total')}: $total)',
                            style: TextStyle(fontSize: 12, color: subTextCol, fontWeight: FontWeight.w500),
                          ),
                        ],
                      ),
                      const SizedBox(height: 5),
                      LayoutBuilder(
                        builder: (context, constraints) {
                          final barWidth = constraints.maxWidth * ratio;
                          final maleWidth = barWidth * maleShare;
                          final femaleWidth = barWidth - maleWidth;
                          return Stack(
                            children: [
                              Container(
                                width: constraints.maxWidth,
                                height: 12,
                                decoration: BoxDecoration(
                                  color: Colors.grey.withValues(alpha: 0.14),
                                  borderRadius: BorderRadius.circular(8),
                                ),
                              ),
                              Row(
                                children: [
                                  Container(
                                    width: maleWidth,
                                    height: 12,
                                    decoration: BoxDecoration(
                                      color: const Color(0xFF2563EB),
                                      borderRadius: BorderRadius.horizontal(
                                        left: const Radius.circular(8),
                                        right: Radius.circular(femaleWidth <= 0 ? 8 : 0),
                                      ),
                                    ),
                                  ),
                                  Container(
                                    width: femaleWidth,
                                    height: 12,
                                    decoration: BoxDecoration(
                                      color: const Color(0xFFEC4899),
                                      borderRadius: BorderRadius.horizontal(
                                        left: Radius.circular(maleWidth <= 0 ? 8 : 0),
                                        right: const Radius.circular(8),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          );
                        },
                      ),
                    ],
                  ),
                );
              }).toList(),
            ),
        ],
      ),
    );

    return LayoutBuilder(
      builder: (context, constraints) {
        if (constraints.maxWidth >= 900) {
          return Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(flex: 4, child: donutCard),
              const SizedBox(width: 16),
              Expanded(flex: 6, child: barCard),
            ],
          );
        }
        return Column(
          children: [
            donutCard,
            const SizedBox(height: 16),
            barCard,
          ],
        );
      },
    );
  }

  Widget _buildGenderLegendItem({
    required Color color,
    required String label,
    required int count,
    required int percent,
    required Color textCol,
    required Color subTextCol,
  }) {
    return Row(
      children: [
        Container(
          width: 14,
          height: 14,
          decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(4)),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: TextStyle(fontSize: 13, color: subTextCol)),
              Text(
                '$count ${AppLanguage.tr('នាក់', 'students')} ($percent%)',
                style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.bold, color: textCol),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildKpiCard({
    required double width,
    required String title,
    required String value,
    required String subtitle,
    required IconData icon,
    required Color color,
    required Color cardBg,
    required Color borderCol,
    required Color textCol,
    required Color subTextCol,
  }) {
    return SizedBox(
      width: width,
      child: Container(
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
          color: cardBg,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: borderCol),
        ),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: color.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Icon(icon, color: color, size: 24),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: TextStyle(fontSize: 12, color: subTextCol, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 4),
                  Text(value, style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: textCol)),
                  const SizedBox(height: 2),
                  Text(subtitle, style: TextStyle(fontSize: 11, color: subTextCol), overflow: TextOverflow.ellipsis),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildBreakdownCard({
    required String title,
    required List<Map<String, dynamic>> items,
    required String labelKey,
    required Color cardBg,
    required Color borderCol,
    required Color textCol,
    required Color subTextCol,
    required bool isDark,
  }) {
    return Container(
      decoration: BoxDecoration(
        color: cardBg,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: borderCol),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.all(18),
            child: Text(title, style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: textCol)),
          ),
          const Divider(height: 1),
          if (items.isEmpty)
            Padding(
              padding: const EdgeInsets.all(24),
              child: Center(child: Text('-', style: TextStyle(color: subTextCol))),
            )
          else
            ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: items.length,
              separatorBuilder: (context, index) => Divider(height: 1, color: borderCol),
              itemBuilder: (context, index) {
                final item = items[index];
                final label = item[labelKey]?.toString() ?? '-';
                final total = item['total'] ?? 0;
                final active = item['active'] ?? 0;
                final grad = item['graduated'] ?? 0;
                final inact = item['inactive'] ?? 0;

                return ListTile(
                  title: Text(label, style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14, color: textCol)),
                  subtitle: Text(
                    'កំពុងរៀន $active · រៀនចប់ $grad · ឈប់ $inact · (ប្រុស ${item['male'] ?? 0} / ស្រី ${item['female'] ?? 0})',
                    style: TextStyle(fontSize: 12, color: subTextCol),
                  ),
                  trailing: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                    decoration: BoxDecoration(
                      color: isDark ? const Color(0xFF0F172A) : AppColors.primary.withValues(alpha: 0.1),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Text(
                      '$total ${AppLanguage.tr('នាក់', 'stu')}',
                      style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold, fontSize: 12),
                    ),
                  ),
                );
              },
            ),
        ],
      ),
    );
  }
}

class _GenderDonutPainter extends CustomPainter {
  final int maleCount;
  final int femaleCount;

  _GenderDonutPainter({required this.maleCount, required this.femaleCount});

  @override
  void paint(Canvas canvas, Size size) {
    final total = maleCount + femaleCount;
    final center = Offset(size.width / 2, size.height / 2);
    final radius = (math.min(size.width, size.height) / 2) - 10;
    const strokeWidth = 18.0;
    final rect = Rect.fromCircle(center: center, radius: radius);

    final bgPaint = Paint()
      ..color = Colors.grey.withValues(alpha: 0.16)
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth;
    canvas.drawCircle(center, radius, bgPaint);

    if (total <= 0) return;

    final maleSweep = (maleCount / total) * 2 * math.pi;
    final femaleSweep = (femaleCount / total) * 2 * math.pi;

    final malePaint = Paint()
      ..color = const Color(0xFF2563EB)
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth
      ..strokeCap = StrokeCap.butt;

    final femalePaint = Paint()
      ..color = const Color(0xFFEC4899)
      ..style = PaintingStyle.stroke
      ..strokeWidth = strokeWidth
      ..strokeCap = StrokeCap.butt;

    const startAngle = -math.pi / 2;
    canvas.drawArc(rect, startAngle, maleSweep, false, malePaint);
    canvas.drawArc(rect, startAngle + maleSweep, femaleSweep, false, femalePaint);
  }

  @override
  bool shouldRepaint(covariant _GenderDonutPainter oldDelegate) {
    return oldDelegate.maleCount != maleCount || oldDelegate.femaleCount != femaleCount;
  }
}
