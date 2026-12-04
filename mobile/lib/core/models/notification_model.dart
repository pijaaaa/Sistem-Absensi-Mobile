class NotificationModel {
  final int id;
  final String title;
  final String body;
  final Map<String, dynamic>? dataJson;
  final DateTime? readAt;
  final DateTime createdAt;

  NotificationModel({
    required this.id,
    required this.title,
    required this.body,
    this.dataJson,
    this.readAt,
    required this.createdAt,
  });

  factory NotificationModel.fromJson(Map<String, dynamic> json) {
    return NotificationModel(
      id: json['id'] ?? 0,
      title: json['title'] ?? '',
      body: json['body'] ?? '',
      // API mengirim `data`; `data_json` tetap didukung untuk cache lama.
      dataJson: (json['data'] ?? json['data_json']) is Map
          ? Map<String, dynamic>.from((json['data'] ?? json['data_json']) as Map)
          : null,
      readAt: json['read_at'] != null ? DateTime.parse(json['read_at']) : null,
      createdAt: json['created_at'] != null ? DateTime.parse(json['created_at']) : DateTime.now(),
    );
  }

  bool get isRead => readAt != null;

  NotificationModel markedRead() => isRead
      ? this
      : NotificationModel(
          id: id,
          title: title,
          body: body,
          dataJson: dataJson,
          readAt: DateTime.now(),
          createdAt: createdAt,
        );
}
