import 'package:flutter/material.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:timezone/data/latest.dart' as tz;
import 'package:timezone/timezone.dart' as tz;
import '../services/api_client.dart';

class GerenteNotificaciones {
  static final GerenteNotificaciones _instancia = GerenteNotificaciones._interno();
  factory GerenteNotificaciones() => _instancia;
  GerenteNotificaciones._interno();

  final FirebaseMessaging _fcm = FirebaseMessaging.instance;
  final FlutterLocalNotificationsPlugin _localNotifications = FlutterLocalNotificationsPlugin();

  static const String _prefsTopicsKey = 'fcm_topics_salones_suscritos';

  /// Topic FCM exclusivo y aislado por salón (evita notificaciones cruzadas entre colegios)
  static String topicParaSalon(int grupoId) => '/topics/salon_$grupoId';

  // ===========================================================================
  // PARTE A: INICIALIZACIÓN Y RECEPCIÓN LOCAL
  // ===========================================================================
  Future<void> inicializar() async {
    tz.initializeTimeZones();

    try {
      const androidSettings = AndroidInitializationSettings('ic_notification');
      const iosSettings = DarwinInitializationSettings();
      const initSettings = InitializationSettings(android: androidSettings, iOS: iosSettings);

      await _localNotifications.initialize(settings: initSettings);
    } catch (e) {
      debugPrint('Aviso iniciando Notificaciones Locales: $e');
    }

    try {
      await _fcm.requestPermission(alert: true, badge: true, sound: true);
      // Desuscribir del topic global legacy para garantizar aislamiento entre salones
      await _fcm.unsubscribeFromTopic('tesoreria');

      FirebaseMessaging.onMessage.listen((RemoteMessage message) {
        _mostrarNotificacionLocal(message);
      });
    } catch (e) {
      debugPrint('Advertencia FCM: $e');
    }
  }

  /// Suscribe el dispositivo SOLO a los topics de los salones a los que pertenece el usuario
  Future<void> sincronizarSuscripcionesSalones(List<int> grupoIds) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final anteriores = (prefs.getStringList(_prefsTopicsKey) ?? []).toSet();
      final nuevos = grupoIds.where((id) => id > 0).map((id) => 'salon_$id').toSet();

      for (final viejo in anteriores.difference(nuevos)) {
        await _fcm.unsubscribeFromTopic(viejo);
      }
      for (final nuevo in nuevos.difference(anteriores)) {
        await _fcm.subscribeToTopic(nuevo);
      }
      await prefs.setStringList(_prefsTopicsKey, nuevos.toList());
    } catch (e) {
      debugPrint('Error sincronizando topics FCM por salón: $e');
    }
  }

  /// Limpia todas las suscripciones de salones al cerrar sesión
  Future<void> desuscribirTodosLosSalones() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final anteriores = prefs.getStringList(_prefsTopicsKey) ?? [];
      for (final topic in anteriores) {
        await _fcm.unsubscribeFromTopic(topic);
      }
      await prefs.remove(_prefsTopicsKey);
    } catch (e) {
      debugPrint('Error desuscribiendo topics FCM: $e');
    }
  }

  Future<void> _mostrarNotificacionLocal(RemoteMessage message) async {
    final notification = message.notification;
    final android = message.notification?.android;

    if (notification != null && android != null) {
      await _localNotifications.show(
        id: notification.hashCode,
        title: notification.title,
        body: notification.body,
        notificationDetails: const NotificationDetails(
          android: AndroidNotificationDetails(
            'canal_tesoreria',
            'Tesoreria Alertas',
            channelDescription: 'Alertas generales y pagos',
            importance: Importance.max,
            priority: Priority.high,
            color: Color(0xFF1E3A8A),
            icon: 'ic_notification',
          ),
        ),
      );
    }
  }

  // Recordatorios Locales
  Future<void> programarRecordatorioDeuda(double montoDeuda) async {
    if (montoDeuda <= 0) {
      await cancelarRecordatorios();
      return;
    }

    await _localNotifications.zonedSchedule(
      id: 0,
      title: 'Recordatorio de Tesorería',
      body: 'Tienes un saldo pendiente de S/ ${montoDeuda.toStringAsFixed(2)}. ¡Evita moras!',
      scheduledDate: _proximaInstancia(9),
      notificationDetails: const NotificationDetails(
        android: AndroidNotificationDetails(
          'canal_recordatorios',
          'Recordatorios de Deuda',
          channelDescription: 'Avisos diarios para estar al día',
          importance: Importance.high,
          priority: Priority.high,
        ),
      ),
      androidScheduleMode: AndroidScheduleMode.exactAllowWhileIdle,
      matchDateTimeComponents: DateTimeComponents.time,
    );
  }

  Future<void> cancelarRecordatorios() async {
    await _localNotifications.cancel(id: 0);
  }

  tz.TZDateTime _proximaInstancia(int hora) {
    final now = tz.TZDateTime.now(tz.local);
    var scheduledDate = tz.TZDateTime(tz.local, now.year, now.month, now.day, hora);
    if (scheduledDate.isBefore(now)) {
      scheduledDate = scheduledDate.add(const Duration(days: 1));
    }
    return scheduledDate;
  }

  // ===========================================================================
  // PARTE B: ENVÍO PUSH SEGURO VÍA BACKEND PHP (SIN LLAVES PRIVADAS EN EL APK)
  // ===========================================================================
  static Future<bool> enviarPush({
    required String tokenDestino,
    required String titulo,
    required String cuerpo,
  }) async {
    if (ApiClient.grupoActivoId <= 0 || tokenDestino == '/topics/salon_0') {
      return false;
    }
    try {
      final res = await ApiClient().post('enviarNotificacionSalon', {
        'titulo': titulo,
        'cuerpo': cuerpo,
      });
      return res['ok'] == true;
    } catch (e) {
      debugPrint('Error enviando push vía API: $e');
      return false;
    }
  }
}
