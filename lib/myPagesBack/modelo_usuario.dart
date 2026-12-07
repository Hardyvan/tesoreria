class Usuario {
  final int id;
  final String uid;
  final String nombre;
  final String celular;
  final String email;
  final String fotoUrl;
  final String rol; // En gestión de salón representa el rol dentro del salón activo
  final String tipoIntegrante; // 'Alumno', 'Padre/Madre', 'Apoderado', 'Tesorero'
  final String nombreAlumno; // Nombre del alumno representado cuando es Padre/Apoderado
  final String direccion;
  final int edad;
  final String sexo;
  final String estado;
  final DateTime? updatedAt;
  final bool terminosAceptados;

  Usuario({
    required this.id,
    this.uid = '',
    required this.nombre,
    required this.celular,
    required this.email,
    required String fotoUrl,
    required this.rol,
    this.tipoIntegrante = 'Alumno',
    this.nombreAlumno = '',
    this.direccion = '',
    this.edad = 0,
    this.sexo = '',
    this.estado = 'activo',
    this.updatedAt,
    this.terminosAceptados = false,
  }) : fotoUrl = (fotoUrl == 'null' || fotoUrl.trim().isEmpty) ? '' : fotoUrl;

  Usuario copyWith({
    int? id,
    String? uid,
    String? nombre,
    String? celular,
    String? email,
    String? fotoUrl,
    String? rol,
    String? tipoIntegrante,
    String? nombreAlumno,
    String? direccion,
    int? edad,
    String? sexo,
    String? estado,
    DateTime? updatedAt,
    bool? terminosAceptados,
  }) {
    return Usuario(
      id: id ?? this.id,
      uid: uid ?? this.uid,
      nombre: nombre ?? this.nombre,
      celular: celular ?? this.celular,
      email: email ?? this.email,
      fotoUrl: fotoUrl ?? this.fotoUrl,
      rol: rol ?? this.rol,
      tipoIntegrante: tipoIntegrante ?? this.tipoIntegrante,
      nombreAlumno: nombreAlumno ?? this.nombreAlumno,
      direccion: direccion ?? this.direccion,
      edad: edad ?? this.edad,
      sexo: sexo ?? this.sexo,
      estado: estado ?? this.estado,
      updatedAt: updatedAt ?? this.updatedAt,
      terminosAceptados: terminosAceptados ?? this.terminosAceptados,
    );
  }

  factory Usuario.desdeMapa(Map<String, dynamic> mapa) {
    return Usuario(
      id: mapa['id'] is int ? mapa['id'] : int.tryParse(mapa['id']?.toString() ?? '0') ?? 0,
      uid: mapa['uid']?.toString() ?? '',
      nombre: mapa['nombre']?.toString() ?? '',
      celular: mapa['celular']?.toString() ?? '',
      email: mapa['email']?.toString() ?? '',
      fotoUrl: mapa['foto_url']?.toString() ?? '',
      rol: mapa['rol']?.toString() ?? 'Miembro',
      tipoIntegrante: mapa['tipo_integrante']?.toString() ?? 'Alumno',
      nombreAlumno: mapa['nombre_alumno']?.toString() ?? '',
      direccion: mapa['direccion']?.toString() ?? '',
      edad: mapa['edad'] is int ? mapa['edad'] : int.tryParse(mapa['edad']?.toString() ?? '0') ?? 0,
      sexo: mapa['sexo']?.toString() ?? '',
      estado: mapa['estado']?.toString() ?? 'activo',
      terminosAceptados: mapa['terminos_aceptados'] == 1 || mapa['terminos_aceptados'] == true,
    );
  }

  Map<String, dynamic> aMapa() {
    return {
      'id': id,
      'uid': uid,
      'nombre': nombre,
      'celular': celular,
      'email': email,
      'foto_url': fotoUrl,
      'rol': rol,
      'tipo_integrante': tipoIntegrante,
      'nombre_alumno': nombreAlumno,
      'direccion': direccion,
      'edad': edad,
      'sexo': sexo,
      'estado': estado,
      'terminos_aceptados': terminosAceptados ? 1 : 0,
    };
  }
}
