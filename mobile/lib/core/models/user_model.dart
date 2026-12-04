class UserModel {
  final int id;
  final String name;
  final String email;
  final String role;
  final EmployeeModel? employee;
  /// Relatif terhadap base URL API, mis. `/users/3/avatar?v=...`.
  final String? avatarUrl;

  /// Password dibuat/direset admin → wajib diganti sebelum memakai aplikasi.
  final bool mustChangePassword;

  UserModel({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    this.employee,
    this.avatarUrl,
    this.mustChangePassword = false,
  });

  factory UserModel.fromJson(Map<String, dynamic> json) => UserModel(
    id: json['id'] as int? ?? 0,
    name: json['name'] as String? ?? '',
    email: json['email'] as String? ?? '',
    role: json['role'] as String? ?? '',
    employee: json['employee'] is Map<String, dynamic>
        ? EmployeeModel.fromJson(json['employee'])
        : null,
    avatarUrl: json['avatar_url'] as String?,
    mustChangePassword: json['must_change_password'] == true,
  );

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'email': email,
    'role': role,
    'avatar_url': ?avatarUrl,
    'must_change_password': mustChangePassword,
    if (employee != null) 'employee': employee!.toJson(),
  };
}

class EmployeeModel {
  final int id;
  final String nip;
  final String name;
  final int? departmentId;
  final String? departmentName;
  final int? workLocationId;
  final WorkLocationModel? workLocation;

  EmployeeModel({
    required this.id,
    required this.nip,
    required this.name,
    this.departmentId,
    this.departmentName,
    this.workLocationId,
    this.workLocation,
  });

  factory EmployeeModel.fromJson(Map<String, dynamic> json) => EmployeeModel(
    id: json['id'] as int? ?? 0,
    nip: json['nip'] as String? ?? '',
    name: json['name'] as String? ?? '',
    // API mengirim objek `department`; `department_id` tetap dibaca untuk data lama.
    departmentId:
        json['department_id'] as int? ??
        (json['department'] is Map ? json['department']['id'] as int? : null),
    departmentName: json['department'] is Map
        ? json['department']['name'] as String?
        : null,
    workLocationId: json['work_location_id'] as int?,
    workLocation: json['work_location'] is Map<String, dynamic>
        ? WorkLocationModel.fromJson(json['work_location'])
        : null,
  );

  Map<String, dynamic> toJson() => {
    'id': id,
    'nip': nip,
    'name': name,
    'department_id': departmentId,
    if (departmentName != null)
      'department': {'id': departmentId, 'name': departmentName},
    'work_location_id': workLocationId,
    if (workLocation != null) 'work_location': workLocation!.toJson(),
  };
}

class WorkLocationModel {
  final int? id;
  final String? name;
  final String? mode;
  final double? lat;
  final double? lng;
  final int? radiusM;
  final String? polygonJson;

  WorkLocationModel({
    this.id,
    this.name,
    this.mode,
    this.lat,
    this.lng,
    this.radiusM,
    this.polygonJson,
  });

  factory WorkLocationModel.fromJson(Map<String, dynamic> json) {
    final rawLat = json['lat'];
    final rawLng = json['lng'];
    return WorkLocationModel(
      id: json['id'] as int?,
      name: json['name'] as String?,
      mode: json['mode'] as String?,
      lat: rawLat == null ? null : double.tryParse(rawLat.toString()),
      lng: rawLng == null ? null : double.tryParse(rawLng.toString()),
      radiusM: json['radius_m'] as int?,
      polygonJson: json['polygon_json'] as String?,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'mode': mode,
    'lat': lat,
    'lng': lng,
    'radius_m': radiusM,
    'polygon_json': polygonJson,
  };
}
