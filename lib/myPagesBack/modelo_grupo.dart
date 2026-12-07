class GrupoTesoreria {
  final int id;
  final String nombre;
  final String tipo;
  final String codigoInvitacion;
  final String miRol;
  final String tipoIntegrante;
  final String? nombreAlumno;
  final int totalMiembros;
  final int limiteMiembros;
  final String? institucion;
  final String? gradoSeccion;
  final int anioEscolar;
  final String? whatsappContacto;
  final String? qrYapeUrl;
  final String? qrPlinUrl;
  final String? googleSheetUrl;

  GrupoTesoreria({
    required this.id,
    required this.nombre,
    required this.tipo,
    required this.codigoInvitacion,
    this.miRol = 'Miembro',
    this.tipoIntegrante = 'Alumno',
    this.nombreAlumno,
    this.totalMiembros = 1,
    this.limiteMiembros = 50,
    this.institucion,
    this.gradoSeccion,
    this.anioEscolar = 2026,
    this.whatsappContacto,
    this.qrYapeUrl,
    this.qrPlinUrl,
    this.googleSheetUrl,
  });

  bool get esAdmin => miRol == 'SuperAdmin' || miRol == 'Admin';
  bool get esSuperAdmin => miRol == 'SuperAdmin';
  int get cuposDisponibles => (limiteMiembros - totalMiembros).clamp(0, limiteMiembros);
  bool get cupoLleno => totalMiembros >= limiteMiembros;

  GrupoTesoreria copyWith({
    int? id,
    String? nombre,
    String? tipo,
    String? codigoInvitacion,
    String? miRol,
    String? tipoIntegrante,
    String? nombreAlumno,
    int? totalMiembros,
    int? limiteMiembros,
    String? institucion,
    String? gradoSeccion,
    int? anioEscolar,
    String? whatsappContacto,
    String? qrYapeUrl,
    String? qrPlinUrl,
    String? googleSheetUrl,
  }) {
    return GrupoTesoreria(
      id: id ?? this.id,
      nombre: nombre ?? this.nombre,
      tipo: tipo ?? this.tipo,
      codigoInvitacion: codigoInvitacion ?? this.codigoInvitacion,
      miRol: miRol ?? this.miRol,
      tipoIntegrante: tipoIntegrante ?? this.tipoIntegrante,
      nombreAlumno: nombreAlumno ?? this.nombreAlumno,
      totalMiembros: totalMiembros ?? this.totalMiembros,
      limiteMiembros: limiteMiembros ?? this.limiteMiembros,
      institucion: institucion ?? this.institucion,
      gradoSeccion: gradoSeccion ?? this.gradoSeccion,
      anioEscolar: anioEscolar ?? this.anioEscolar,
      whatsappContacto: whatsappContacto ?? this.whatsappContacto,
      qrYapeUrl: qrYapeUrl ?? this.qrYapeUrl,
      qrPlinUrl: qrPlinUrl ?? this.qrPlinUrl,
      googleSheetUrl: googleSheetUrl ?? this.googleSheetUrl,
    );
  }

  factory GrupoTesoreria.fromJson(Map<String, dynamic> json) {
    return GrupoTesoreria(
      id: int.tryParse(json['id']?.toString() ?? '0') ?? 0,
      nombre: json['nombre']?.toString() ?? 'Mi Tesorería',
      tipo: json['tipo']?.toString() ?? 'salon',
      codigoInvitacion: json['codigo_invitacion']?.toString() ?? '',
      miRol: json['mi_rol']?.toString() ?? json['rol']?.toString() ?? 'Miembro',
      tipoIntegrante: json['tipo_integrante']?.toString() ?? 'Alumno',
      nombreAlumno: json['nombre_alumno']?.toString(),
      totalMiembros: int.tryParse(json['total_miembros']?.toString() ?? '1') ?? 1,
      limiteMiembros: int.tryParse(json['limite_miembros']?.toString() ?? '50') ?? 50,
      institucion: json['institucion']?.toString(),
      gradoSeccion: json['grado_seccion']?.toString(),
      anioEscolar: int.tryParse(json['anio_escolar']?.toString() ?? '2026') ?? 2026,
      whatsappContacto: json['whatsapp_contacto']?.toString(),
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
      'tipo_integrante': tipoIntegrante,
      'nombre_alumno': nombreAlumno,
      'total_miembros': totalMiembros,
      'limite_miembros': limiteMiembros,
      'institucion': institucion,
      'grado_seccion': gradoSeccion,
      'anio_escolar': anioEscolar,
      'whatsapp_contacto': whatsappContacto,
      'qr_yape_url': qrYapeUrl,
      'qr_plin_url': qrPlinUrl,
      'google_sheet_url': googleSheetUrl,
    };
  }
}
