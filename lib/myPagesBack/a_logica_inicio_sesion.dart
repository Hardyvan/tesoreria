import 'dart:io';
import 'package:flutter/material.dart';
import 'package:firebase_auth/firebase_auth.dart';
import 'modelo_usuario.dart';
import 'l_servicio_autenticacion.dart';
import 'm_repositorio_usuarios.dart';
import '../myPagesTema/c_formatos.dart';
import '../services/api_upload_service.dart';

class ControladorAuth extends ChangeNotifier {
  final ServicioAutenticacion _authService = ServicioAutenticacion();
  final RepositorioUsuarios _repoUsuarios = RepositorioUsuarios();

  Usuario? _usuarioActual;
  bool _cargando = false;
  
  bool _recordarUsuario = false;
  String _emailGuardado = '';
  String _passwordGuardado = '';

  Usuario? get usuarioActual => _usuarioActual;
  bool get cargando => _cargando;
  bool get esAdmin => _usuarioActual?.rol == 'Admin' || _usuarioActual?.rol == 'SuperAdmin';
  
  bool get recordarUsuario => _recordarUsuario;
  String get emailGuardado => _emailGuardado;
  String get passwordGuardado => _passwordGuardado;

  // ---------------------------------------------------------------------------
  // VERIFICAR SESIÃ“N INICIAL Y RECORDAR
  // ---------------------------------------------------------------------------
  Future<bool> verificarSesion() async {
    _cargando = true;
    notifyListeners();

    try {
      await cargarPreferencias();
      
      final user = _authService.usuarioFirebaseActual;
      if (user != null) {
        if (!user.emailVerified && user.email != 'testplay@insoft.pe') {
          await _authService.cerrarSesion();
          return false;
        }
        
        final result = await _repoUsuarios.sincronizarUsuarioBD(
          user.uid, user.email ?? '', user.displayName ?? 'Usuario', user.photoURL ?? ''
        );
        
        if (result['error'] != null) {
           return false; // Bloqueado u otro error
        }

        _usuarioActual = result['usuario'];
        
        if (result['status'] == 'UsuarioIncompleto') return true; 
        if (result['status'] == 'UsuarioNuevo') return true; // También necesita completar perfil
        if (result['status'] == 'OK') return true;
      }
      
    } catch (e) {
      debugPrint('Error verificando sesión SRP: $e');
    } finally {
      _cargando = false;
      notifyListeners();
    }
    return false;
  }

  Future<void> cargarPreferencias() async {
    final prefs = await _authService.cargarPreferencias();
    _recordarUsuario = prefs['recordar_usuario'] == 'true';
    _emailGuardado = prefs['email_guardado'] ?? '';
    _passwordGuardado = prefs['password_guardado'] ?? '';
    notifyListeners();
  }

  Future<void> guardarPreferencias(String email, String password, bool recordar) async {
    await _authService.guardarPreferencias(email, password, recordar);
    _recordarUsuario = recordar;
    _emailGuardado = email;
    _passwordGuardado = recordar ? password : '';
  }

  // ---------------------------------------------------------------------------
  // INICIO DE SESIÃ“N TRADICIONAL (Correo y ContraseÃ±a)
  // ---------------------------------------------------------------------------
  Future<String?> iniciarSesion(String correo, String password) async {
    _cargando = true;
    notifyListeners();

    try {
      final cred = await _authService.iniciarSesionConCorreo(correo, password);
      
      if (cred.user != null) {
        if (!cred.user!.emailVerified && cred.user!.email != 'testplay@insoft.pe') {
          await _authService.cerrarSesion();
          return 'Debes validar tu correo antes de ingresar. Revisa tu bandeja.';
        }

        final result = await _repoUsuarios.sincronizarUsuarioBD(
          cred.user!.uid, cred.user!.email ?? '', cred.user!.displayName ?? 'Usuario', cred.user!.photoURL ?? ''
        );

        if (result['error'] != null) return result['error'];
        _usuarioActual = result['usuario'];
        
        if (result['status'] == 'UsuarioIncompleto' || result['status'] == 'UsuarioNuevo') {
           return 'UsuarioIncompleto';
        }
        return null; // OK
      }
      return 'Credenciales incorrectas.';
    } on FirebaseAuthException catch (e) {
      if (e.code == 'user-not-found' || e.code == 'wrong-password' || e.code == 'invalid-credential') return 'Usuario o contraseÃ±a incorrectos.';
      return 'Error de acceso: ${e.message}';
    } catch (e) {
      return 'Error interno: $e';
    } finally {
      _cargando = false;
      notifyListeners();
    }
  }

  // ---------------------------------------------------------------------------
  // RECUPERACION DE CONTRASEÑA
  // ---------------------------------------------------------------------------
  Future<String?> enviarCorreoRecuperacion(String correo) async {
    _cargando = true;
    notifyListeners();

    try {
      if (correo.trim().isEmpty) return 'Por favor, ingresa tu correo electrónico.';
      await _authService.enviarCorreoRecuperacion(correo);
      return null; // OK
    } on FirebaseAuthException catch (e) {
      if (e.code == 'user-not-found') return 'No hay ningún usuario registrado con este correo.';
      return 'Error al enviar recuperación: ${e.message}';
    } catch (e) {
      return 'Error interno: $e';
    } finally {
      _cargando = false;
      notifyListeners();
    }
  }

  // ---------------------------------------------------------------------------
  // INICIO DE SESION GOOGLE
  // ---------------------------------------------------------------------------
  Future<String?> ingresarConGoogle() async {
    _cargando = true;
    notifyListeners();

    try {
      final cred = await _authService.iniciarSesionConGoogle();
      if (cred == null) return 'Inicio de sesión cancelado por el usuario.';

      if (cred.user != null) {
        final result = await _repoUsuarios.sincronizarUsuarioBD(
          cred.user!.uid, cred.user!.email ?? '', cred.user!.displayName ?? 'Usuario', cred.user!.photoURL ?? ''
        );

        if (result['error'] != null) return result['error'];
        _usuarioActual = result['usuario'];
        
        // 'UsuarioNuevo' también necesita completar perfil (celular vacío)
        if (result['status'] == 'UsuarioIncompleto' || result['status'] == 'UsuarioNuevo') {
          return 'UsuarioIncompleto';
        }
        return null; // OK
      }
      return 'No se pudo obtener la información del usuario de Google.';
    } catch (e) {
      return 'Error al iniciar con Google: $e';
    } finally {
      _cargando = false;
      notifyListeners();
    }
  }

  // ---------------------------------------------------------------------------
  // REGISTRO CON CONTROL TRANSACCIONAL (SRP)
  // ---------------------------------------------------------------------------
  Future<String?> registrarUsuarioCorreo({
    required String email, required String password, required String nombre,
    required String celular, required String direccion, required int edad, required String sexo
  }) async {
    final nombreFormateado = nombre.toCapitalized();
    _cargando = true;
    notifyListeners();

    User? usuarioMecanismoTemporal;

    try {
      // 0. Validación de Celular Único en MySQL (Check preventivo antes de tocar Firebase)
      if (celular.isNotEmpty) {
        final enUso = await _repoUsuarios.verificarCelularEnUso(celular);
        if (enUso) return 'El número de celular ya está registrado con otra cuenta.';
      }

      // 1. Fase Nube (CreaciÃ³n Firebase)
      final credential = await _authService.crearUsuarioConCorreo(email, password);
      if (credential.user == null) return 'Error creando cuenta auth.';
      usuarioMecanismoTemporal = credential.user;

      // 2. Fase Servidor SQL (AquÃ­ ocurre el riesgo de fantasmas)
      final errorInsertSQL = await _repoUsuarios.insertarUsuarioEnBD(
        uid: credential.user!.uid,
        nombre: nombreFormateado, email: email, celular: celular, 
        direccion: direccion, edad: edad, sexo: sexo
      );

      if (errorInsertSQL != null) {
        // ï¼¼(Âº_Âº)/ ROLLBACK ACTIVO ï¼¼(Âº_Âº)/
        await _authService.purgarUsuarioEnNube(usuarioMecanismoTemporal!);
        return errorInsertSQL; // Devuelve al UI el error sin crear un huÃ©rfano
      }

      // 3. Fase Verificación
      await _authService.enviarCorreoValidacion(credential.user!);
      return 'VERIFICACION_ENVIADA';

    } on FirebaseAuthException catch (e) {
      if (e.code == 'email-already-in-use') return 'Este correo ya esta registrado. Inicia sesión.';
      return 'Error Auth: ${e.message}';
    } catch (e) {
      return 'Error crítico al registrar: $e';
    } finally {
      _cargando = false;
      notifyListeners();
    }
  }

  // ---------------------------------------------------------------------------
  // UTILIDADES DEL PERFIL
  // ---------------------------------------------------------------------------
  Future<String?> completarPerfil({
    required String nombre, required String celular, required String direccion, required int edad, required String sexo
  }) async {
    final nombreFormateado = nombre.toCapitalized();
    if (_usuarioActual == null) return 'Usuario no logueado.';

    // Verificar celular único (si cambió o es nuevo)
    if (celular.isNotEmpty) {
      final enUso = await _repoUsuarios.verificarCelularEnUso(celular, excluirId: _usuarioActual!.id);
      if (enUso) return 'El número de celular ya está registrado con otra cuenta.'; 
    }

    final userCompleto = await _repoUsuarios.guardarPerfilCompletado(_usuarioActual!, nombreFormateado, celular, direccion, edad, sexo);
    if (userCompleto != null) {
      _usuarioActual = userCompleto;
      notifyListeners();
      return null; // Éxito
    }
    return 'Error al guardar los datos en el servidor.';
  }

  Future<String?> actualizarCelular(String nuevoCelular) async {
    if (_usuarioActual == null) return 'Usuario no logueado';

    // Verificar si el celular ya existe en otro usuario
    final enUso = await _repoUsuarios.verificarCelularEnUso(nuevoCelular, excluirId: _usuarioActual!.id);
    if (enUso) return 'El celular ya está en uso por otra persona';

    final r = await _repoUsuarios.actualizarElementoUsuario(_usuarioActual!, celular: nuevoCelular);
    if (r != null) { _usuarioActual = r; notifyListeners(); return null; }
    return 'Error al actualizar el celular';
  }

  Future<bool> actualizarFoto(String nuevaUrl) async {
    if (_usuarioActual == null) return false;
    final r = await _repoUsuarios.actualizarElementoUsuario(_usuarioActual!, fotoUrl: nuevaUrl);
    if (r != null) { _usuarioActual = r; notifyListeners(); return true; }
    return false;
  }

  Future<String?> aceptarTerminos() async {
    if (_usuarioActual == null) return 'Usuario no logueado.';
    final exito = await _repoUsuarios.aceptarTerminos(_usuarioActual!.id);
    if (exito) {
      _usuarioActual = _usuarioActual!.copyWith(terminosAceptados: true);
      notifyListeners();
      return null;
    }
    return 'Error al registrar la aceptación en el servidor.';
  }

  Future<String?> subirImagenStorage(File imagen) async {
    _cargando = true;
    notifyListeners();
    
    // Llamada directa al API Bunker Bypasseando Firebase!
    final result = await ApiUploadService().uploadFile(imagen);
    
    _cargando = false;
    notifyListeners();
    
    if (result['ok']) {
       return result['url']; // URL exacta para guardar en local y BD MySQL
    } else {
       debugPrint("Fallo Bunker: ${result['msj']}");
       return null; 
    }
  }

  Future<void> cerrarSesion() async {
    _usuarioActual = null;
    await _authService.cerrarSesion();
    notifyListeners();
  }
}
