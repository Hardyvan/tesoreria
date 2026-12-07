import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import 'package:font_awesome_flutter/font_awesome_flutter.dart';
import 'package:url_launcher/url_launcher.dart';

import '../myPagesBack/a_logica_inicio_sesion.dart';
import '../myPagesBack/b_logica_estado_financiero.dart';
import '../myPagesBack/e_logica_actividades.dart';
import '../myPagesBack/f_logica_perfil.dart';
import '../myPagesBack/controlador_grupo.dart';
import '../myPages/b_estado_financiero.dart';
import '../myPages/f_perfil.dart';
import '../myMenu/d_historial_pagos.dart';
import '../myMenu/b_rutas_app.dart';
import '../myPages/e_actividades.dart';
import '../myPages/selector_tesorerias.dart';
import '../myPages/modal_pagar_qr.dart';

class MenuPrincipal extends StatefulWidget {
  const MenuPrincipal({super.key});

  @override
  State<MenuPrincipal> createState() => _MenuPrincipalState();
}

class _MenuPrincipalState extends State<MenuPrincipal> {
  int _indiceActual = 0;
  bool _cargandoInicial = true;

  Future<void> _abrirWhatsApp(ControladorGrupo grupoCtrl) async {
    final grupo = grupoCtrl.grupoActual;
    final rawNumero = (grupo?.whatsappContacto ?? '').replaceAll(RegExp(r'[^0-9]'), '');

    if (rawNumero.isEmpty) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('El tesorero de este salón aún no configuró un número de WhatsApp.')),
        );
      }
      return;
    }

    final numero = rawNumero.length == 9 ? '51$rawNumero' : rawNumero;
    final nombreSalon = grupo?.nombre ?? 'mi salón';
    final mensaje = 'Hola, tengo una consulta sobre mi estado de pagos en "$nombreSalon".';
    final uri = Uri.parse('https://wa.me/$numero?text=${Uri.encodeComponent(mensaje)}');

    try {
      if (!await launchUrl(uri, mode: LaunchMode.externalApplication)) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('No se pudo abrir WhatsApp')),
          );
        }
      }
    } catch (e) {
      debugPrint('Error lanzando URL: $e');
    }
  }

  void _cerrarSesionCompleta(BuildContext context) {
    final auth = Provider.of<ControladorAuth>(context, listen: false);
    Provider.of<ControladorGrupo>(context, listen: false).limpiarEstado();
    Provider.of<ControladorFinanzas>(context, listen: false).limpiarEstadoCompleto();
    Provider.of<ControladorActividades>(context, listen: false).limpiarEstado();
    Provider.of<ControladorUsuarios>(context, listen: false).limpiarEstado();
    auth.cerrarSesion();
    Navigator.pushNamedAndRemoveUntil(context, RutasApp.inicioSesion, (route) => false);
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      unawaited(_inicializarSalonYDatos());
    });
  }

  /// Secuencia ordenada sin condiciones de carrera:
  /// 1. Validar usuario + perfil completo
  /// 2. Cargar salones (misGrupos) y fijar ApiClient.grupoActivoId
  /// 3. Si tiene 0 salones -> redirigir a Onboarding (PantallaBienvenidaSalon)
  /// 4. Precargar datos estrictamente del salón activo
  Future<void> _inicializarSalonYDatos() async {
    final auth = Provider.of<ControladorAuth>(context, listen: false);
    final grupoCtrl = Provider.of<ControladorGrupo>(context, listen: false);
    final finanzas = Provider.of<ControladorFinanzas>(context, listen: false);
    final actividadesCtrl = Provider.of<ControladorActividades>(context, listen: false);

    final user = auth.usuarioActual;
    if (user == null) {
      if (mounted) {
        unawaited(Navigator.pushNamedAndRemoveUntil(context, RutasApp.inicioSesion, (_) => false));
      }
      return;
    }

    if (user.celular.isEmpty) {
      if (mounted) {
        unawaited(Navigator.pushReplacementNamed(context, '/completar_perfil'));
      }
      return;
    }

    // 1. Asegurar que los salones del usuario estén cargados ANTES de pedir finanzas
    await grupoCtrl.cargarMisGrupos(user.id);
    if (!mounted) return;

    if (!grupoCtrl.tieneGrupos) {
      unawaited(Navigator.pushReplacementNamed(context, RutasApp.bienvenidaSalon));
      return;
    }

    setState(() => _cargandoInicial = false);

    // 2. Precargar datos aislados del salón activo
    unawaited(finanzas.recargarParaGrupo(user.id));
    if (grupoCtrl.esAdminActual) {
      unawaited(actividadesCtrl.listarActividades());
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = Provider.of<ControladorAuth>(context);
    final grupoCtrl = Provider.of<ControladorGrupo>(context);

    if (_cargandoInicial && !grupoCtrl.tieneGrupos) {
      return Scaffold(
        backgroundColor: Theme.of(context).scaffoldBackgroundColor,
        body: const Center(child: CircularProgressIndicator()),
      );
    }

    // Permisos reales del usuario DENTRO del salón activo
    final esAdminEnSalon = grupoCtrl.esAdminActual;
    final grupoIdActivo = grupoCtrl.grupoActual?.id ?? 0;

    // DEFINICIÓN DINÁMICA DE VISTAS SEGÚN ROL EN EL SALÓN ACTIVO
    // Cada vista tiene ValueKey(grupoIdActivo) para reiniciar filtros locales al cambiar de salón
    final List<Widget> vistas = [
      ListaDeudores(key: ValueKey('deudores_$grupoIdActivo')),
      HistorialPagos(key: ValueKey('pagos_$grupoIdActivo')),
    ];
    final List<NavigationDestination> botonesNavegacion = [
      const NavigationDestination(
        icon: Icon(Icons.people_alt_outlined),
        label: 'Estado',
      ),
      const NavigationDestination(
        icon: Icon(Icons.history_edu),
        label: 'Pagos',
      ),
    ];

    if (esAdminEnSalon) {
      vistas.add(GestionActividades(key: ValueKey('actividades_$grupoIdActivo')));
      botonesNavegacion.add(const NavigationDestination(
        icon: Icon(Icons.event_note_outlined),
        label: 'Actividades',
      ));
    }

    vistas.add(PerfilUsuario(key: ValueKey('perfil_$grupoIdActivo')));
    botonesNavegacion.add(const NavigationDestination(
      icon: Icon(Icons.person_outline),
      label: 'Perfil',
    ));

    // PROTECCIÓN CONTRA CRASH AL CAMBIAR DE UN SALÓN ADMIN (4 TABS) A MIEMBRO (3 TABS)
    final indiceSeguro = (_indiceActual >= vistas.length) ? 0 : _indiceActual;

    final isDark = Theme.of(context).brightness == Brightness.dark;
    final grupoActual = grupoCtrl.grupoActual;
    final nombreGrupo = grupoActual?.nombre ?? 'Tesorería InSOFT';
    final codigoInvitacion = grupoActual?.codigoInvitacion ?? '';
    final cupoTexto = grupoActual != null
        ? '${grupoActual.totalMiembros}/${grupoActual.limiteMiembros} integrantes'
        : '';

    return Scaffold(
      backgroundColor: Theme.of(context).scaffoldBackgroundColor,
      appBar: AppBar(
        title: InkWell(
          onTap: () => SelectorTesoreriasSheet.mostrar(context),
          borderRadius: BorderRadius.circular(20),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.16),
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: Colors.white24),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Flexible(
                  child: Text(
                    nombreGrupo,
                    style: const TextStyle(
                      fontFamily: 'Poppins',
                      fontWeight: FontWeight.bold,
                      color: Colors.white,
                      fontSize: 15,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                const SizedBox(width: 4),
                const Icon(Icons.arrow_drop_down_rounded, color: Colors.white, size: 22),
              ],
            ),
          ),
        ),
        centerTitle: true,
        backgroundColor: Theme.of(context).primaryColor,
        elevation: 2,
        iconTheme: const IconThemeData(color: Colors.white),
        actions: [
          IconButton(
            icon: const Icon(Icons.swap_horiz_rounded),
            tooltip: 'Mis Salones',
            onPressed: () => SelectorTesoreriasSheet.mostrar(context),
          ),
        ],
      ),
      drawer: ClipRRect(
        borderRadius: const BorderRadius.only(
          topRight: Radius.circular(32),
          bottomRight: Radius.circular(32),
        ),
        child: Drawer(
          child: ListView(
            padding: EdgeInsets.zero,
            children: [
              DrawerHeader(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    colors: [
                      Theme.of(context).primaryColor,
                      Theme.of(context).colorScheme.secondary,
                    ],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [
                    Text(
                      nombreGrupo,
                      style: const TextStyle(
                        fontFamily: 'Poppins',
                        color: Colors.white,
                        fontSize: 18,
                        fontWeight: FontWeight.w900,
                        letterSpacing: 0.4,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    const SizedBox(height: 4),
                    Wrap(
                      spacing: 6,
                      runSpacing: 4,
                      children: [
                        if (codigoInvitacion.isNotEmpty)
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: 0.2),
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Text(
                              'Código: $codigoInvitacion',
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 11,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                          ),
                        if (cupoTexto.isNotEmpty)
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            decoration: BoxDecoration(
                              color: Colors.black.withValues(alpha: 0.2),
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Text(
                              cupoTexto,
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 10,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      '${auth.usuarioActual?.nombre ?? ''} (${grupoCtrl.rolActualEnGrupo})',
                      style: TextStyle(
                        fontFamily: 'Inter',
                        color: Colors.white.withValues(alpha: 0.88),
                        fontSize: 13,
                        fontWeight: FontWeight.bold,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                ),
              ),
              ListTile(
                leading: const Icon(Icons.switch_account_rounded),
                title: const Text('Mis Salones / Tesorerías', style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text('Cambiar, crear o unirte a otro salón', style: TextStyle(color: Theme.of(context).colorScheme.secondary, fontSize: 11)),
                iconColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                textColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                onTap: () {
                  Navigator.pop(context);
                  SelectorTesoreriasSheet.mostrar(context);
                },
              ),
              ListTile(
                leading: const Icon(Icons.dashboard_outlined),
                title: const Text('Control de Caja', style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text('Saldo y descarga de reportes', style: TextStyle(color: Theme.of(context).colorScheme.secondary)),
                iconColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                textColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                onTap: () {
                  Navigator.pop(context);
                  Navigator.pushNamed(context, '/portal_financiero');
                },
              ),
              ListTile(
                leading: const Icon(Icons.assessment_outlined),
                title: const Text('Kardex de Movimientos', style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text('Historial completo de caja', style: TextStyle(color: Theme.of(context).colorScheme.secondary)),
                iconColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                textColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                onTap: () {
                  Navigator.pop(context);
                  Navigator.pushNamed(context, '/reportes');
                },
              ),
              ListTile(
                leading: const Icon(Icons.bar_chart),
                title: const Text('Balance por Fechas', style: TextStyle(fontWeight: FontWeight.bold)),
                subtitle: Text('Ingresos, gastos y utilidades', style: TextStyle(color: Theme.of(context).colorScheme.secondary)),
                iconColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                textColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                onTap: () {
                  Navigator.pop(context);
                  Navigator.pushNamed(context, '/reportes_avanzados');
                },
              ),
              const Divider(),
              ListTile(
                leading: const Icon(Icons.analytics, color: Colors.teal),
                title: const Text('Recaudación y Deudores', style: TextStyle(fontWeight: FontWeight.bold, color: Colors.teal)),
                subtitle: const Text('Metas de cobro y lista de deudas', style: TextStyle(color: Colors.teal)),
                onTap: () {
                  Navigator.pop(context);
                  Navigator.pushNamed(context, '/insoft_analytics');
                },
              ),
              ListTile(
                leading: const Icon(Icons.qr_code_2_rounded, color: Color(0xFF742284)),
                title: const Text('Pagar con Yape / Plin', style: TextStyle(fontWeight: FontWeight.bold, color: Color(0xFF742284))),
                subtitle: const Text('Ver QR del salón y enviar comprobante', style: TextStyle(fontSize: 11)),
                onTap: () {
                  Navigator.pop(context);
                  ModalPagarQr.mostrar(context);
                },
              ),
              if (esAdminEnSalon) ...[
                const Divider(),
                ListTile(
                  leading: const Icon(Icons.tune_rounded, color: Colors.indigo),
                  title: const Text(
                    'Configuración del Salón',
                    style: TextStyle(color: Colors.indigo, fontWeight: FontWeight.bold),
                  ),
                  subtitle: const Text('QR Yape/Plin, WhatsApp, código y Sheets', style: TextStyle(color: Colors.grey, fontSize: 11)),
                  onTap: () {
                    Navigator.pop(context);
                    Navigator.pushNamed(context, RutasApp.configuracionSalon);
                  },
                ),
                ListTile(
                  leading: const Icon(Icons.settings_suggest_rounded, color: Colors.indigo),
                  title: const Text(
                    'Ajustes de Administrador',
                    style: TextStyle(color: Colors.indigo, fontWeight: FontWeight.bold),
                  ),
                  subtitle: const Text('Sincronizar Sheets y mantenimiento', style: TextStyle(color: Colors.grey)),
                  onTap: () {
                    Navigator.pop(context);
                    Navigator.pushNamed(context, '/ajustes_admin');
                  },
                ),
              ],
              const Divider(),
              ListTile(
                leading: const Icon(Icons.logout),
                title: const Text('Cerrar Sesión', style: TextStyle(fontWeight: FontWeight.bold)),
                iconColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                textColor: isDark ? Colors.white : Theme.of(context).primaryColor,
                onTap: () => _cerrarSesionCompleta(context),
              ),
            ],
          ),
        ),
      ),
      body: IndexedStack(
        key: ValueKey('stack_$grupoIdActivo'),
        index: indiceSeguro,
        children: vistas,
      ),
      floatingActionButton: _construirFAB(context, grupoCtrl, indiceSeguro),
      bottomNavigationBar: Container(
        decoration: BoxDecoration(
          border: Border(
            top: BorderSide(
              color: isDark
                  ? Colors.white.withValues(alpha: 0.05)
                  : Colors.black.withValues(alpha: 0.05),
              width: 1,
            ),
          ),
        ),
        child: NavigationBar(
          labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
          selectedIndex: indiceSeguro,
          onDestinationSelected: (i) => setState(() => _indiceActual = i),
          destinations: botonesNavegacion,
        ),
      ),
    );
  }

  Widget? _construirFAB(BuildContext context, ControladorGrupo grupoCtrl, int indiceSeguro) {
    final esAdmin = grupoCtrl.esAdminActual;
    if (esAdmin && indiceSeguro == 2) {
      return FloatingActionButton.extended(
        heroTag: 'fab_actividad',
        backgroundColor: Theme.of(context).primaryColor,
        onPressed: () => Navigator.pushNamed(context, '/crear_actividad'),
        icon: const Icon(Icons.add, color: Colors.white),
        label: const Text('NUEVA ACTIVIDAD', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
      );
    }

    if (indiceSeguro == 1 || indiceSeguro == 0) {
      return FloatingActionButton.extended(
        heroTag: 'fab_ayuda',
        onPressed: () => _abrirWhatsApp(grupoCtrl),
        backgroundColor: const Color(0xFF25D366),
        icon: const FaIcon(FontAwesomeIcons.whatsapp, color: Colors.white),
        label: const Text('Consultar Tesorero', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
      );
    }

    return null;
  }
}
