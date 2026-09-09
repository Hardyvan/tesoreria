class GrupoTesoreria {
  final int id;
  final String nombre;
  final String tipo;
  final String codigoInvitacion;
  final String miRol;
  final int totalMiembros;
  final String? qrYapeUrl;
  final String? qrPlinUrl;
  final String? googleSheetUrl;

  GrupoTesoreria({
    required this.id,
    required this.nombre,
    required this.tipo,
    required this.codigoInvitacion,
    this.miRol = 'Miembro',
    this.totalMiembros = 1,
    this.qrYapeUrl,
    this.qrPlinUrl,
    this.googleSheetUrl,
  });

  bool get esAdmin => miRol == 'SuperAdmin' || miRol == 'Admin';
  bool get esSuperAdmin => miRol == 'SuperAdmin';

  factory GrupoTesoreria.fromJson(Map<String, dynamic> json) {
    return GrupoTesoreria(
      id: int.tryParse(json['id']?.toString() ?? '1') ?? 1,
      nombre: json['nombre']?.toString() ?? 'Mi Tesorería',
      tipo: json['tipo']?.toString() ?? 'general',
      codigoInvitacion: json['codigo_invitacion']?.toString() ?? 'DSI-2026',
      miRol: json['mi_rol']?.toString() ?? json['rol']?.toString() ?? 'Miembro',
      totalMiembros: int.tryParse(json['total_miembros']?.toString() ?? '1') ?? 1,
      qrYapeUrl: json['qr_yape_url']?.toString(),
      qrPlinUrl: json['qr_plin_url']?.toString(),
      googleSheetUrl: json['google_sheet_url']?.toString(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'nombre': nombre,
      'tipo': tipo,
      'codigo_invitacion': codigoInvitacion,
      'mi_rol': miRol,
      'total_miembros': totalMiembros,
      'qr_yape_url': qrYapeUrl,
      'qr_plin_url': qrPlinUrl,
      'google_sheet_url': googleSheetUrl,
    };
  }
}
