// Announcement model for Master Admin / Sub-Admin push notifications and inbox.

class AnnouncementModel {
  final int id;
  final String title;
  final String body;
  final String targetRole;
  final String? targetDepartment;
  final int? targetYearLevel;
  final int? targetClassId;
  final String? targetClassName;
  final String? targetGeneration;
  final int sentCount;
  final String senderName;
  final String senderRole;
  final bool isRead;
  final DateTime? createdAt;

  AnnouncementModel({
    required this.id,
    required this.title,
    required this.body,
    required this.targetRole,
    this.targetDepartment,
    this.targetYearLevel,
    this.targetClassId,
    this.targetClassName,
    this.targetGeneration,
    this.sentCount = 0,
    required this.senderName,
    required this.senderRole,
    this.isRead = false,
    this.createdAt,
  });

  factory AnnouncementModel.fromJson(Map<String, dynamic> json) {
    return AnnouncementModel(
      id: json['id'] is int ? json['id'] : int.tryParse('${json['id']}') ?? 0,
      title: (json['title'] ?? '').toString(),
      body: (json['body'] ?? '').toString(),
      targetRole: (json['target_role'] ?? 'all').toString(),
      targetDepartment: json['target_department']?.toString(),
      targetYearLevel: json['target_year_level'] == null
          ? null
          : int.tryParse('${json['target_year_level']}'),
      targetClassId: json['target_class_id'] == null
          ? null
          : int.tryParse('${json['target_class_id']}'),
      targetClassName: json['target_class_name']?.toString(),
      targetGeneration: json['target_generation']?.toString(),
      sentCount: json['sent_count'] is int
          ? json['sent_count']
          : int.tryParse('${json['sent_count'] ?? 0}') ?? 0,
      senderName: (json['sender_name'] ?? 'Admin').toString(),
      senderRole: (json['sender_role'] ?? 'admin').toString(),
      isRead: json['is_read'] == true,
      createdAt: json['created_at'] != null
          ? DateTime.tryParse(json['created_at'].toString())?.toLocal()
          : null,
    );
  }
}
