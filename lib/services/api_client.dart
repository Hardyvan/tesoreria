import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:flutter/foundation.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:firebase_auth/firebase_auth.dart';
import 'package:device_info_plus/device_info_plus.dart';

class ApiClient {
  static final ApiClient _instance = ApiClient._internal();
  factory ApiClient() => _instance;
  ApiClient._internal();

  // Ruta hacia el router central (refactorizado)
  String get _gatewayUrl => dotenv.env['API_GATEWAY_URL'] ?? 'https://api.insoft.com.pe/pollito/upload/api_tesoreria/index.php';

  final String _secretKey = 'Insoft2026_SecureKey';

  /// ID y metadatos del Salón activo actualmente en la sesión (0 = ninguno seleccionado aún)
  static int grupoActivoId = 0;
  static String nombreGrupoActivo = 'InSOFT Tesorería';
  static String subtituloGrupoActivo = 'Gestión Financiera y Auditoría';

  Future<Map<String, dynamic>> post(String accion, [Map<String, dynamic>? payload]) async {
    try {
      final Map<String, dynamic> body = Map<String, dynamic>.from(payload ?? {});
      body['accion'] = accion;

      // Inyectar ID del salón activo de forma global (Multi-Tenancy)
      if (!body.containsKey('grupoId') && grupoActivoId > 0) {
        body['grupoId'] = grupoActivoId;
      }

      // Inyectar UID y Token criptográfico de Firebase automáticamente si hay sesión activa
      final currentUser = FirebaseAuth.instance.currentUser;
      String? firebaseIdToken;
      if (currentUser != null) {
        if (!body.containsKey('adminUid')) {
          body['adminUid'] = currentUser.uid;
        }
        try {
          firebaseIdToken = await currentUser.getIdToken();
        } catch (e) {
          debugPrint('Aviso obteniendo Firebase ID Token: $e');
        }
      }

      // Inyectar nombre del dispositivo
      if (!body.containsKey('dispositivo')) {
        try {
          final deviceInfo = DeviceInfoPlugin();
          if (defaultTargetPlatform == TargetPlatform.android) {
            final androidInfo = await deviceInfo.androidInfo;
            body['dispositivo'] = '${androidInfo.brand} ${androidInfo.model}';
          } else if (defaultTargetPlatform == TargetPlatform.iOS) {
            final iosInfo = await deviceInfo.iosInfo;
            body['dispositivo'] = iosInfo.name;
          } else {
            body['dispositivo'] = 'Web/Desktop API';
          }
        } catch (_) {
          body['dispositivo'] = 'Flutter API';
        }
      }

      final headers = <String, String>{
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $_secretKey',
      };
      if (firebaseIdToken != null && firebaseIdToken.isNotEmpty) {
        headers['X-Firebase-Token'] = firebaseIdToken;
      }

      final response = await http.post(
        Uri.parse(_gatewayUrl),
        headers: headers,
        body: jsonEncode(body),
      ).timeout(
        const Duration(seconds: 12),
        onTimeout: () => http.Response('{"ok":false,"msj":"Tiempo de espera agotado"}', 408),
      );

      if (response.statusCode == 200 ||
          response.statusCode == 400 ||
          response.statusCode == 401 ||
          response.statusCode == 403 ||
          response.statusCode == 404 ||
          response.statusCode == 500) {
        try {
          final data = jsonDecode(response.body);
          if (data is Map<String, dynamic>) {
            data['httpStatus'] = response.statusCode;
            return data;
          }
        } catch (_) {
          // Cuerpo no JSON
        }
      }

      return {
        'ok': false,
        'httpStatus': response.statusCode,
        'msj': 'Error HTTP ${response.statusCode}: ${response.reasonPhrase}'
      };
    } catch (e) {
      debugPrint('Error en ApiClient.post($accion): $e');
      return {
        'ok': false,
        'msj': 'Sin conexión con el servidor: $e'
      };
    }
  }

  Future<Map<String, dynamic>> uploadImage(Uint8List bytes, String filename) async {
    try {
      final request = http.MultipartRequest('POST', Uri.parse(_gatewayUrl));
      request.headers['Authorization'] = 'Bearer $_secretKey';

      final currentUser = FirebaseAuth.instance.currentUser;
      if (currentUser != null) {
        request.fields['adminUid'] = currentUser.uid;
        try {
          final token = await currentUser.getIdToken();
          if (token != null && token.isNotEmpty) {
            request.headers['X-Firebase-Token'] = token;
          }
        } catch (_) {}
      }

      final multipartFile = http.MultipartFile.fromBytes(
        'archivo',
        bytes,
        filename: filename,
      );
      request.files.add(multipartFile);

      final streamedResponse = await request.send();
      final response = await http.Response.fromStream(streamedResponse);

      if (response.statusCode == 200) {
        return jsonDecode(response.body) as Map<String, dynamic>;
      } else {
        return {'ok': false, 'msj': 'Error al subir archivo: ${response.statusCode}'};
      }
    } catch (e) {
      debugPrint('Error ApiClient (uploadImage): $e');
      return {'ok': false, 'msj': 'Error de conexión con el servidor'};
    }
  }
}
