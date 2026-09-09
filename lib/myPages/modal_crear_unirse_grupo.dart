import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../myPagesBack/a_logica_inicio_sesion.dart';
import '../myPagesBack/controlador_grupo.dart';
import '../myPagesBack/b_logica_estado_financiero.dart';
import '../myPagesBack/e_logica_actividades.dart';
import '../myPagesTema/a_tema.dart';
import '../myPagesTema/b_ui_kit.dart';

class ModalCrearUnirseGrupo extends StatefulWidget {
  final int tabInicial;

  const ModalCrearUnirseGrupo({super.key, this.tabInicial = 0});

  static Future<void> mostrar(BuildContext context, {int tabInicial = 0}) {
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => ModalCrearUnirseGrupo(tabInicial: tabInicial),
    );
  }

  @override
  State<ModalCrearUnirseGrupo> createState() => _ModalCrearUnirseGrupoState();
}

class _ModalCrearUnirseGrupoState extends State<ModalCrearUnirseGrupo> with SingleTickerProviderStateMixin {
  late TabController _tabController;
  final TextEditingController _nombreCtrl = TextEditingController();
  final TextEditingController _codigoCtrl = TextEditingController();
  
  String _tipoSeleccionado = 'salon';
  bool _procesando = false;

  final List<Map<String, dynamic>> _plantillas = [
    {
      'id': 'salon',
      'nombre': 'Salón / Promo',
      'icono': Icons.school_rounded,
      'color': Colors.indigo,
      'desc': 'Cuotas mensuales, multas y asistencia',
    },
    {
      'id': 'deporte',
      'nombre': 'Club / Pichanga',
      'icono': Icons.sports_soccer_rounded,
      'color': Colors.green,
      'desc': 'Canchas, arbitraje, indumentaria',
    },
    {
      'id': 'vecinos',
      'nombre': 'Junta Vecinal',
      'icono': Icons.apartment_rounded,
      'color': Colors.teal,
      'desc': 'Mantenimiento, luz, vigilancia',
    },
    {
      'id': 'viaje',
      'nombre': 'Viaje / Amigos',
      'icono': Icons.flight_takeoff_rounded,
      'color': Colors.amber.shade800,
      'desc': 'Fondo común y división de gastos',
    },
    {
      'id': 'evento',
      'nombre': 'Pro-Fondos / Evento',
      'icono': Icons.celebration_rounded,
      'color': Colors.deepOrange,
      'desc': 'Tickets, donaciones y recaudación',
    },
    {
      'id': 'general',
      'nombre': 'Tesorería Libre',
      'icono': Icons.account_balance_wallet_rounded,
      'color': Colors.purple,
      'desc': 'Ingresos y egresos estándar',
    },
  ];

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 2, vsync: this, initialIndex: widget.tabInicial);
  }

  @override
  void dispose() {
    _tabController.dispose();
    _nombreCtrl.dispose();
    _codigoCtrl.dispose();
    super.dispose();
  }

  Future<void> _ejecutarCrearGrupo() async {
    final nombre = _nombreCtrl.text.trim();
    if (nombre.isEmpty) {
      ManejadorErrores.mostrarErrorMensaje(context, 'Ingresa el nombre de tu tesorería');
      return;
    }

    final auth = Provider.of<ControladorAuth>(context, listen: false);
    final grupoCtrl = Provider.of<ControladorGrupo>(context, listen: false);
    final finanzasCtrl = Provider.of<ControladorFinanzas>(context, listen: false);
    final actividadesCtrl = Provider.of<ControladorActividades>(context, listen: false);

    setState(() => _procesando = true);
    await HapticFeedback.mediumImpact();

    final usuarioId = auth.usuarioActual?.id ?? 1;
    final exito = await grupoCtrl.crearGrupo(
      nombre: nombre,
      tipo: _tipoSeleccionado,
      usuarioId: usuarioId,
    );

    if (!mounted) return;
    setState(() => _procesando = false);

    if (exito) {
      Navigator.pop(context);
      finanzasCtrl.invalidarCache();
      await actividadesCtrl.listarActividades();
      if (!mounted) return;
      ManejadorErrores.mostrarMensajeExito(
        context,
        '¡Tesorería "$nombre" creada con éxito! Código: ${grupoCtrl.grupoActual?.codigoInvitacion}',
      );
    } else {
      ManejadorErrores.mostrarErrorMensaje(
        context,
        grupoCtrl.mensajeError ?? 'Error al crear la tesorería',
      );
    }
  }

  Future<void> _ejecutarUnirseGrupo() async {
    final codigo = _codigoCtrl.text.trim().toUpperCase();
    if (codigo.isEmpty) {
      ManejadorErrores.mostrarErrorMensaje(context, 'Ingresa el código de invitación');
      return;
    }

    final auth = Provider.of<ControladorAuth>(context, listen: false);
    final grupoCtrl = Provider.of<ControladorGrupo>(context, listen: false);
    final finanzasCtrl = Provider.of<ControladorFinanzas>(context, listen: false);
    final actividadesCtrl = Provider.of<ControladorActividades>(context, listen: false);

    setState(() => _procesando = true);
    await HapticFeedback.mediumImpact();

    final usuarioId = auth.usuarioActual?.id ?? 1;
    final res = await grupoCtrl.unirseAGrupo(
      codigo: codigo,
      usuarioId: usuarioId,
    );

    if (!mounted) return;
    setState(() => _procesando = false);

    if (res['ok'] == true) {
      Navigator.pop(context);
      finanzasCtrl.invalidarCache();
      await actividadesCtrl.listarActividades();
      if (!mounted) return;
      ManejadorErrores.mostrarMensajeExito(context, res['msj'] ?? '¡Te has unido con éxito!');
    } else {
      ManejadorErrores.mostrarErrorMensaje(context, res['msj'] ?? 'No se pudo unir al grupo');
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;

    return Container(
      height: MediaQuery.of(context).size.height * 0.85,
      decoration: BoxDecoration(
        color: isDark ? ColoresApp.superficieOscura : ColoresApp.superficieClara,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.2),
            blurRadius: 20,
            offset: const Offset(0, -5),
          ),
        ],
      ),
      child: SafeArea(
        child: Column(
          children: [
            const SizedBox(height: 12),
            // Tirador superior (Drag handle)
            Container(
              width: 44,
              height: 5,
              decoration: BoxDecoration(
                color: Colors.grey.withValues(alpha: 0.3),
                borderRadius: BorderRadius.circular(10),
              ),
            ),
            const SizedBox(height: 16),

            // Selector de Pestañas (TabBar)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: Container(
                padding: const EdgeInsets.all(4),
                decoration: BoxDecoration(
                  color: isDark ? Colors.white10 : Colors.grey.shade200,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: TabBar(
                  controller: _tabController,
                  indicator: BoxDecoration(
                    color: isDark ? theme.colorScheme.primary : Colors.white,
                    borderRadius: BorderRadius.circular(10),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.08),
                        blurRadius: 6,
                        offset: const Offset(0, 2),
                      ),
                    ],
                  ),
                  labelColor: isDark ? Colors.white : theme.colorScheme.primary,
                  unselectedLabelColor: isDark ? Colors.white60 : Colors.black54,
                  labelStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                  tabs: const [
                    Tab(icon: Icon(Icons.add_circle_outline_rounded, size: 18), text: 'Crear Tesorería'),
                    Tab(icon: Icon(Icons.group_add_rounded, size: 18), text: 'Unirme con Código'),
                  ],
                ),
              ),
            ),

            const SizedBox(height: 14),

            // Contenido de las pestañas
            Expanded(
              child: TabBarView(
                controller: _tabController,
                children: [
                  _construirTabCrear(theme, isDark),
                  _construirTabUnirse(theme, isDark),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _construirTabCrear(ThemeData theme, bool isDark) {
    return SingleChildScrollView(
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 8),
      physics: const BouncingScrollPhysics(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Crea tu espacio financiero',
            style: theme.textTheme.titleMedium?.copyWith(
              fontWeight: FontWeight.w800,
              fontSize: 18,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            'Obtendrás un código único para invitar a tus miembros y gestionar cobros.',
            style: theme.textTheme.bodySmall?.copyWith(
              color: isDark ? Colors.white60 : Colors.black54,
            ),
          ),
          const SizedBox(height: 16),

          // Nombre de la Tesorería
          CampoTextoPersonalizado(
            controller: _nombreCtrl,
            label: 'Nombre de la Tesorería / Grupo',
            hint: 'Ej. 5to B Secundaria, FC Los Amigos...',
            prefixIcon: Icons.edit_rounded,
            textCapitalization: TextCapitalization.words,
          ),
          const SizedBox(height: 20),

          // Título Selección de Plantilla
          Text(
            'SELECCIONA EL TIPO DE GRUPO',
            style: theme.textTheme.labelMedium?.copyWith(
              color: isDark ? Colors.blue.shade300 : Colors.blue.shade900,
              fontWeight: FontWeight.bold,
              letterSpacing: 0.8,
            ),
          ),
          const SizedBox(height: 10),

          // Grid de Plantillas
          GridView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            itemCount: _plantillas.length,
            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: 2,
              crossAxisSpacing: 10,
              mainAxisSpacing: 10,
              childAspectRatio: 1.45,
            ),
            itemBuilder: (context, index) {
              final p = _plantillas[index];
              final esSeleccionado = _tipoSeleccionado == p['id'];
              final Color colorPlantilla = p['color'];

              return InkWell(
                onTap: () {
                  HapticFeedback.lightImpact();
                  setState(() => _tipoSeleccionado = p['id']);
                },
                borderRadius: BorderRadius.circular(14),
                child: Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: esSeleccionado
                        ? colorPlantilla.withValues(alpha: 0.15)
                        : (isDark ? Colors.white.withValues(alpha: 0.05) : Colors.grey.shade100),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(
                      color: esSeleccionado ? colorPlantilla : Colors.transparent,
                      width: 2,
                    ),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Icon(p['icono'], color: colorPlantilla, size: 24),
                          if (esSeleccionado)
                            Icon(Icons.check_circle_rounded, color: colorPlantilla, size: 18),
                        ],
                      ),
                      const SizedBox(height: 6),
                      Text(
                        p['nombre'],
                        style: TextStyle(
                          fontWeight: FontWeight.bold,
                          fontSize: 13,
                          color: isDark ? Colors.white : Colors.black87,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      const SizedBox(height: 2),
                      Text(
                        p['desc'],
                        style: TextStyle(
                          fontSize: 10,
                          color: isDark ? Colors.white54 : Colors.black54,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                  ),
                ),
              );
            },
          ),

          const SizedBox(height: 24),

          // Botón Crear
          BotonGradiente(
            text: 'CREAR MI TESORERÍA',
            icon: Icons.rocket_launch_rounded,
            isLoading: _procesando,
            onPressed: _procesando ? null : _ejecutarCrearGrupo,
          ),
          const SizedBox(height: 20),
        ],
      ),
    );
  }

  Widget _construirTabUnirse(ThemeData theme, bool isDark) {
    return SingleChildScrollView(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 16),
      physics: const BouncingScrollPhysics(),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          const SizedBox(height: 20),
          Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              color: Colors.blue.withValues(alpha: 0.12),
              shape: BoxShape.circle,
            ),
            child: const Icon(Icons.qr_code_scanner_rounded, size: 48, color: Colors.blue),
          ),
          const SizedBox(height: 20),
          Text(
            'Ingresa el Código de Invitación',
            style: theme.textTheme.titleMedium?.copyWith(
              fontWeight: FontWeight.w800,
              fontSize: 18,
            ),
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 6),
          Text(
            'Pídele al tesorero de tu grupo el código de 6 u 8 caracteres (ej. DSI-2026).',
            style: theme.textTheme.bodySmall?.copyWith(
              color: isDark ? Colors.white60 : Colors.black54,
            ),
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 30),

          // Campo Código en Mayúsculas con espaciado
          CampoTextoPersonalizado(
            controller: _codigoCtrl,
            label: 'CÓDIGO DE INVITACIÓN',
            hint: 'EJ: TES-8492',
            prefixIcon: Icons.vpn_key_rounded,
            textAlign: TextAlign.center,
            textCapitalization: TextCapitalization.characters,
            letterSpacing: 3.0,
          ),
          const SizedBox(height: 32),

          BotonGradiente(
            text: 'UNIRME A ESTA TESORERÍA',
            icon: Icons.login_rounded,
            isLoading: _procesando,
            onPressed: _procesando ? null : _ejecutarUnirseGrupo,
          ),
          const SizedBox(height: 20),
        ],
      ),
    );
  }
}
