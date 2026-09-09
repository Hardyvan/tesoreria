import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_client.dart';
import 'modelo_grupo.dart';

class ControladorGrupo extends ChangeNotifier {
  final ApiClient _api = ApiClient();
  
  List<GrupoTesoreria> _misGrupos = [];
  GrupoTesoreria? _grupoActual;
  bool _cargando = false;
  String? _mensajeError;

  List<GrupoTesoreria> get misGrupos => _misGrupos;
  GrupoTesoreria? get grupoActual => _grupoActual;
  bool get cargando => _cargando;
  String? get mensajeError => _mensajeError;

  /// Cargar la lista de tesorerías a las que pertenece el usuario
  Future<void> cargarMisGrupos(int usuarioId) async {
    _cargando = true;
    _mensajeError = null;
    notifyListeners();

    try {
      final res = await _api.post('misGrupos', {'usuarioId': usuarioId});
      if (res['ok'] == true && res['datos'] != null) {
        final List lista = res['datos'];
        _misGrupos = lista.map((item) => GrupoTesoreria.fromJson(item)).toList();

        // Recuperar último grupo activo guardado en preferencias
        final prefs = await SharedPreferences.getInstance();
        final ultimoId = prefs.getInt('ultimo_grupo_id') ?? 1;

        if (_misGrupos.isNotEmpty) {
          _grupoActual = _misGrupos.firstWhere(
            (g) => g.id == ultimoId,
            orElse: () => _misGrupos.first,
          );
          ApiClient.grupoActivoId = _grupoActual!.id;
        }
      } else {
        _mensajeError = res['msj'] ?? 'Error al obtener tus tesorerías';
      }
    } catch (e) {
      _mensajeError = 'Error de conexión: $e';
    } finally {
      _cargando = false;
      notifyListeners();
    }
  }

  /// Cambiar de Tesorería activa en tiempo real
  Future<void> cambiarGrupoActivo(GrupoTesoreria nuevoGrupo) async {
    _grupoActual = nuevoGrupo;
    ApiClient.grupoActivoId = nuevoGrupo.id;

    // Guardar preferencia para recordar al volver a abrir la app
    final prefs = await SharedPreferences.getInstance();
    await prefs.setInt('ultimo_grupo_id', nuevoGrupo.id);

    notifyListeners();
  }

  /// Crear una nueva Tesorería con código de invitación único
  Future<bool> crearGrupo({
    required String nombre,
    required String tipo,
    required int usuarioId,
  }) async {
    _cargando = true;
    _mensajeError = null;
    notifyListeners();

    try {
      final res = await _api.post('crearGrupo', {
        'nombre': nombre,
        'tipo': tipo,
        'usuarioId': usuarioId,
      });

      if (res['ok'] == true && res['grupo'] != null) {
        final nuevoGrupo = GrupoTesoreria.fromJson(res['grupo']);
        _misGrupos.insert(0, nuevoGrupo);
        await cambiarGrupoActivo(nuevoGrupo);
        _cargando = false;
        notifyListeners();
        return true;
      } else {
        _mensajeError = res['msj'] ?? 'No se pudo crear la tesorería';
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

  /// Unirse a una Tesorería existente mediante Código de Invitación
  Future<Map<String, dynamic>> unirseAGrupo({
    required String codigo,
    required int usuarioId,
  }) async {
    _cargando = true;
    _mensajeError = null;
    notifyListeners();

    try {
      final res = await _api.post('unirseGrupo', {
        'codigo': codigo.trim().toUpperCase(),
        'usuarioId': usuarioId,
      });

      if (res['ok'] == true && res['grupo'] != null) {
        final grupoUnido = GrupoTesoreria.fromJson(res['grupo']);
        
        // Si no está en la lista local, agregarlo
        final index = _misGrupos.indexWhere((g) => g.id == grupoUnido.id);
        if (index == -1) {
          _misGrupos.add(grupoUnido);
        } else {
          _misGrupos[index] = grupoUnido;
        }

        await cambiarGrupoActivo(grupoUnido);
        _cargando = false;
        notifyListeners();
        return {'ok': true, 'msj': res['msj'] ?? '¡Te has unido exitosamente!'};
      } else {
        _mensajeError = res['msj'] ?? 'Código inválido o tesorería inactiva';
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
}
