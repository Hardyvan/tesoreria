import 'dart:async';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_client.dart';
import 'k_gerente_notificaciones.dart';
import 'modelo_grupo.dart';

class ControladorGrupo extends ChangeNotifier {
  final ApiClient _api = ApiClient();

  List<GrupoTesoreria> _misGrupos = [];
  GrupoTesoreria? _grupoActual;
  bool _cargando = false;
  bool _inicializado = false;
  int _usuarioCargadoId = 0;
  String? _mensajeError;

  List<GrupoTesoreria> get misGrupos => _misGrupos;
  GrupoTesoreria? get grupoActual => _grupoActual;
  bool get cargando => _cargando;
  bool get inicializado => _inicializado;
  bool get tieneGrupos => _misGrupos.isNotEmpty && _grupoActual != null;
  String? get mensajeError => _mensajeError;

  /// Permisos reales dentro del salón activo (fuente única de verdad en UI)
  bool get esAdminActual => _grupoActual?.esAdmin ?? false;
  bool get esSuperAdminActual => _grupoActual?.esSuperAdmin ?? false;
  String get rolActualEnGrupo => _grupoActual?.miRol ?? 'Miembro';

  void _aplicarMetadatosGlobales(GrupoTesoreria? grupo) {
    if (grupo == null) {
      ApiClient.grupoActivoId = 0;
      ApiClient.nombreGrupoActivo = 'InSOFT Tesorería';
      ApiClient.subtituloGrupoActivo = 'Gestión Financiera y Auditoría';
    } else {
      ApiClient.grupoActivoId = grupo.id;
      ApiClient.nombreGrupoActivo = grupo.nombre;
      final partes = <String>[];
      if (grupo.institucion != null && grupo.institucion!.trim().isNotEmpty) {
        partes.add(grupo.institucion!.trim());
      }
      if (grupo.gradoSeccion != null && grupo.gradoSeccion!.trim().isNotEmpty) {
        partes.add(grupo.gradoSeccion!.trim());
      }
      ApiClient.subtituloGrupoActivo = partes.isNotEmpty
          ? partes.join(' • ')
          : 'Auditoría y Control Financiero';
    }
  }

  /// Limpia todo el estado en memoria (llamar al cerrar sesión)
  void limpiarEstado() {
    _misGrupos = [];
    _grupoActual = null;
    _cargando = false;
    _inicializado = false;
    _usuarioCargadoId = 0;
    _mensajeError = null;
    _aplicarMetadatosGlobales(null);
    unawaited(GerenteNotificaciones().desuscribirTodosLosSalones());
    notifyListeners();
  }

  /// Cargar la lista de salones/tesorerías a las que pertenece el usuario
  Future<bool> cargarMisGrupos(int usuarioId, {bool forzar = false}) async {
    if (!forzar && _inicializado && _usuarioCargadoId == usuarioId && _misGrupos.isNotEmpty) {
      return true;
    }

    _cargando = true;
    _mensajeError = null;
    notifyListeners();

    try {
      final res = await _api.post('misGrupos', {'usuarioId': usuarioId});
      if (res['ok'] == true && res['datos'] != null) {
        final List lista = res['datos'];
        _misGrupos = lista.map((item) => GrupoTesoreria.fromJson(Map<String, dynamic>.from(item))).toList();
        _usuarioCargadoId = usuarioId;
        _inicializado = true;

        final prefs = await SharedPreferences.getInstance();
        final ultimoId = prefs.getInt('ultimo_grupo_id_$usuarioId') ?? 0;

        if (_misGrupos.isNotEmpty) {
          _grupoActual = _misGrupos.firstWhere(
            (g) => g.id == ultimoId,
            orElse: () => _misGrupos.first,
          );
          _aplicarMetadatosGlobales(_grupoActual);
        } else {
          _grupoActual = null;
          _aplicarMetadatosGlobales(null);
        }
        unawaited(
          GerenteNotificaciones().sincronizarSuscripcionesSalones(
            _misGrupos.map((g) => g.id).toList(),
          ),
        );
        return true;
      } else {
        _mensajeError = res['msj'] ?? 'Error al obtener tus tesorerías';
        return false;
      }
    } catch (e) {
      _mensajeError = 'Error de conexión: $e';
      return false;
    } finally {
      _cargando = false;
      notifyListeners();
    }
  }

  /// Cambiar de Salón / Tesorería activa en tiempo real
  Future<void> cambiarGrupoActivo(GrupoTesoreria nuevoGrupo, {int? usuarioId}) async {
    _grupoActual = nuevoGrupo;
    _aplicarMetadatosGlobales(nuevoGrupo);
    unawaited(
      GerenteNotificaciones().sincronizarSuscripcionesSalones(
        _misGrupos.map((g) => g.id).toList(),
      ),
    );

    final uid = usuarioId ?? _usuarioCargadoId;
    if (uid > 0) {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setInt('ultimo_grupo_id_$uid', nuevoGrupo.id);
    }

    notifyListeners();
  }

  /// Crear un nuevo Salón / Tesorería con código de invitación único y límite de integrantes
  Future<bool> crearGrupo({
    required String nombre,
    required String tipo,
    required int usuarioId,
    String? institucion,
    String? gradoSeccion,
    String? whatsappContacto,
    int limiteMiembros = 50,
  }) async {
    _cargando = true;
    _mensajeError = null;
    notifyListeners();

    try {
      final res = await _api.post('crearGrupo', {
        'nombre': nombre,
        'tipo': tipo,
        'usuarioId': usuarioId,
        'institucion': institucion,
        'grado_seccion': gradoSeccion,
        'whatsapp_contacto': whatsappContacto,
        'limite_miembros': limiteMiembros,
      });

      if (res['ok'] == true && res['grupo'] != null) {
        final nuevoGrupo = GrupoTesoreria.fromJson(Map<String, dynamic>.from(res['grupo']));
        _misGrupos.insert(0, nuevoGrupo);
        _usuarioCargadoId = usuarioId;
        _inicializado = true;
        await cambiarGrupoActivo(nuevoGrupo, usuarioId: usuarioId);
        _cargando = false;
        notifyListeners();
        return true;
      } else {
        _mensajeError = res['msj'] ?? 'No se pudo crear el salón';
        _cargando = false;
        notifyListeners();
        return false;
      }
    } catch (e) {
      _mensajeError = 'Error de conexión: $e';
      _cargando = false;
      notifyListeners();
      return false;
    }
  }

  /// Unirse a un Salón existente mediante Código de Invitación
  Future<Map<String, dynamic>> unirseAGrupo({
    required String codigo,
    required int usuarioId,
    String tipoIntegrante = 'Padre/Madre',
    String? nombreAlumno,
  }) async {
    _cargando = true;
    _mensajeError = null;
    notifyListeners();

    try {
      final res = await _api.post('unirseGrupo', {
        'codigo': codigo.trim().toUpperCase(),
        'usuarioId': usuarioId,
        'tipo_integrante': tipoIntegrante,
        'nombre_alumno': nombreAlumno?.trim(),
      });

      if (res['ok'] == true && res['grupo'] != null) {
        final grupoUnido = GrupoTesoreria.fromJson(Map<String, dynamic>.from(res['grupo']));

        final index = _misGrupos.indexWhere((g) => g.id == grupoUnido.id);
        if (index == -1) {
          _misGrupos.add(grupoUnido);
        } else {
          _misGrupos[index] = grupoUnido;
        }

        _usuarioCargadoId = usuarioId;
        _inicializado = true;
        await cambiarGrupoActivo(grupoUnido, usuarioId: usuarioId);
        _cargando = false;
        notifyListeners();
        return {'ok': true, 'msj': res['msj'] ?? '¡Te has unido exitosamente!'};
      } else {
        _mensajeError = res['msj'] ?? 'Código inválido o salón inactivo';
        _cargando = false;
        notifyListeners();
        return {'ok': false, 'msj': _mensajeError};
      }
    } catch (e) {
      _mensajeError = 'Error de conexión: $e';
      _cargando = false;
      notifyListeners();
      return {'ok': false, 'msj': _mensajeError};
    }
  }

  /// Actualizar datos del salón activo (solo Admin/SuperAdmin del salón)
  Future<Map<String, dynamic>> actualizarGrupoActual({
    String? nombre,
    String? institucion,
    String? gradoSeccion,
    String? whatsappContacto,
    String? qrYapeUrl,
    String? qrPlinUrl,
    String? googleSheetUrl,
  }) async {
    if (_grupoActual == null) {
      return {'ok': false, 'msj': 'No hay salón activo.'};
    }
    try {
      final res = await _api.post('actualizarGrupo', {
        'grupoId': _grupoActual!.id,
        'nombre': ?nombre,
        'institucion': ?institucion,
        'grado_seccion': ?gradoSeccion,
        'whatsapp_contacto': ?whatsappContacto,
        'qr_yape_url': ?qrYapeUrl,
        'qr_plin_url': ?qrPlinUrl,
        'google_sheet_url': ?googleSheetUrl,
      });

      if (res['ok'] == true) {
        final actualizado = _grupoActual!.copyWith(
          nombre: (nombre != null && nombre.trim().isNotEmpty) ? nombre.trim() : null,
          institucion: institucion,
          gradoSeccion: gradoSeccion,
          whatsappContacto: whatsappContacto,
          qrYapeUrl: qrYapeUrl,
          qrPlinUrl: qrPlinUrl,
          googleSheetUrl: googleSheetUrl,
        );
        _grupoActual = actualizado;
        _aplicarMetadatosGlobales(actualizado);
        final idx = _misGrupos.indexWhere((g) => g.id == actualizado.id);
        if (idx != -1) _misGrupos[idx] = actualizado;
        notifyListeners();
      }
      return res;
    } catch (e) {
      return {'ok': false, 'msj': 'Error de conexión: $e'};
    }
  }

  /// Regenerar código de invitación del salón (solo SuperAdmin)
  Future<Map<String, dynamic>> regenerarCodigoActual() async {
    if (_grupoActual == null) return {'ok': false, 'msj': 'No hay salón activo.'};
    try {
      final res = await _api.post('regenerarCodigoGrupo', {'grupoId': _grupoActual!.id});
      if (res['ok'] == true && res['codigo_invitacion'] != null) {
        final actualizado = _grupoActual!.copyWith(
          codigoInvitacion: res['codigo_invitacion'].toString(),
        );
        _grupoActual = actualizado;
        final idx = _misGrupos.indexWhere((g) => g.id == actualizado.id);
        if (idx != -1) _misGrupos[idx] = actualizado;
        notifyListeners();
      }
      return res;
    } catch (e) {
      return {'ok': false, 'msj': 'Error de conexión: $e'};
    }
  }
}
