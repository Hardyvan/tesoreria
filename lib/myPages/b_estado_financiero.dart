import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../myPagesBack/b_logica_estado_financiero.dart';
import '../../myPagesBack/a_logica_inicio_sesion.dart';
import '../../myPagesBack/controlador_grupo.dart';
import '../../myPagesTema/a_tema.dart';
import '../myPagesTema/b_ui_kit.dart';
import '../myPagesTema/e_termometro.dart';
import '../myPagesTema/c_formatos.dart';
import 'dart:async';
import 'dart:io';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:font_awesome_flutter/font_awesome_flutter.dart';
import 'package:image_picker/image_picker.dart';
import '../../myPagesBack/f_logica_perfil.dart';
import '../../myPagesBack/e_logica_actividades.dart';
import '../../myPagesBack/modelo_usuario.dart';
import '../../myPagesBack/modelo_actividad.dart';
import '../../myPagesBack/modelo_pago.dart';
import '../../myPagesBack/h_servicio_pdf.dart';
import '../myPagesTema/i_servicio_descargas.dart';
import '../myMenu/d_historial_pagos.dart';
import 'package:intl/intl.dart';

class ListaDeudores extends StatefulWidget {
  const ListaDeudores({super.key});

  @override
  State<ListaDeudores> createState() => _ListaDeudoresState();
}

class _ListaDeudoresState extends State<ListaDeudores> {
  final TextEditingController _searchCtrl = TextEditingController();
  String _searchQuery = '';
  int? _actividadSeleccionadaId;

  @override
  void initState() {
    super.initState();
    Future.delayed(Duration.zero, _cargarDatos);
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _cargarDatos() async {
    final finanzas = context.read<ControladorFinanzas>();
    if (finanzas.listaDeudores.isEmpty || finanzas.metasActividades.isEmpty) {
      await Future.wait([
        finanzas.obtenerMetasActividades(),
        finanzas.obtenerReporteDeudores(),
      ]);
    }
  }

  // MEJORA: Movido fuera del build para no instanciar la función en cada renderizado
  Future<void> _descargarPdfDeudores() async {
    unawaited(HapticFeedback.lightImpact());
    final scaffoldMessenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    
    unawaited(showDialog(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => const Center(
        child: CircularProgressIndicator(color: Colors.white),
      ),
    ));
    
    try {
      final bytes = await ServicioPdf.generarPdfBytes(2); // 2 = Estado de Alumnos (Deudores)
      navigator.pop(); // Ocultar spinner
      
      if (bytes != null) {
        final timestamp = DateFormat('yyyyMMdd_HHmm').format(DateTime.now());
        final nomArchivo = 'Reporte_Estado_Alumnos_$timestamp.pdf';
        
        await navigator.push(
          MaterialPageRoute(
            builder: (ctx) => VistaPreviaPdfPage(
              pdfBytes: bytes,
              titulo: 'Estado de Alumnos',
              nombreArchivo: nomArchivo,
            ),
          ),
        );
      } else {
        scaffoldMessenger.showSnackBar(
          const SnackBar(content: Text('Error al generar el reporte de deudores'), backgroundColor: ColoresApp.error),
        );
      }
    } catch (e) {
      navigator.pop(); // Cerrar spinner si falla
      scaffoldMessenger.showSnackBar(
        SnackBar(content: Text('Ocurrió un error: $e'), backgroundColor: ColoresApp.error),
      );
    }
  }

  String _quitarAcentos(String texto) {
    const conAcento = 'ÀÁÂÃÄÅàáâãäåÒÓÔÕÕÖØòóôõöøÈÉÊËèéêëðÇçÐÌÍÎÏìíîïÙÚÛÜùúûüÑñŠšŸÿýŽž';
    const sinAcento = 'AAAAAAaaaaaaOOOOOOOooooooEEEEeeeeeCcDIIIIiiiiUUUUuuuuNnSsYyyZz';
    String res = texto;
    for (int i = 0; i < conAcento.length; i++) {
      res = res.replaceAll(conAcento[i], sinAcento[i]);
    }
    return res;
  }

  @override
  Widget build(BuildContext context) {
    final finanzas = context.watch<ControladorFinanzas>();
    final esAdmin = context.watch<ControladorGrupo>().esAdminActual;
    final proveedorTema = context.watch<ProveedorTema>();

    final bool esModoOscuro = proveedorTema.modoTema == ThemeMode.dark ||
        (proveedorTema.modoTema == ThemeMode.system && MediaQuery.platformBrightnessOf(context) == Brightness.dark);
    final Color colorPrimarioBase = proveedorTema.colorTema;

    final queryLimpio = _quitarAcentos(_searchQuery.toLowerCase().trim());
    final palabrasBusqueda = queryLimpio.isEmpty ? <String>[] : queryLimpio.split(RegExp(r'\s+'));

    final deudoresFiltrados = palabrasBusqueda.isEmpty
        ? finanzas.listaDeudores
        : finanzas.listaDeudores.where((alumno) {
      final nombreCompleto = _quitarAcentos(alumno['nombre'].toString().toLowerCase());
      return palabrasBusqueda.every((palabra) => nombreCompleto.contains(palabra));
    }).toList();

    return RefreshIndicator(
      onRefresh: () async {
        await _cargarDatosForzado();
      },
      child: finanzas.cargando && finanzas.listaDeudores.isEmpty
          ? const Center(child: CircularProgressIndicator())
          : ListView.builder(
        padding: const EdgeInsets.only(
          top: DimensionesApp.paddingEstandar,
          bottom: 80,
        ),
        itemCount: deudoresFiltrados.length + 3,
        itemBuilder: (context, index) {
          if (index == 0) {
            return RepaintBoundary(
              child: TermometroActividades(
                metas: finanzas.metasActividades,
                cargando: finanzas.cargando,
                actividadSeleccionadaId: _actividadSeleccionadaId,
                onActividadSelected: (id) async {
                  setState(() {
                    _actividadSeleccionadaId = id;
                  });
                  await finanzas.obtenerReporteDeudores(actividadId: id);
                },
              ),
            );
          }

          if (index == 1) {
            final tieneFiltro = _actividadSeleccionadaId != null;
            String tituloFiltro = 'Estado Financiero';
            if (tieneFiltro) {
              final meta = finanzas.metasActividades.firstWhere(
                (m) => m['id'] == _actividadSeleccionadaId,
                orElse: () => {'titulo': 'Actividad'},
              );
              tituloFiltro = 'Filtro: ${meta['titulo']}';
            }
            return Padding(
              padding: const EdgeInsets.symmetric(horizontal: DimensionesApp.paddingEstandar, vertical: 8).copyWith(bottom: 0),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Expanded(
                    child: Text(
                      tituloFiltro,
                      style: Theme.of(context).textTheme.titleLarge?.copyWith(
                        fontWeight: FontWeight.bold,
                        color: esModoOscuro ? Colors.white : colorPrimarioBase,
                      ),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                  if (esAdmin) ...[
                    IconButton(
                      icon: const Icon(Icons.picture_as_pdf_rounded, color: Colors.red),
                      tooltip: 'Exportar PDF de Deudores',
                      onPressed: _descargarPdfDeudores,
                    ),
                  ],
                  if (tieneFiltro)
                    TextButton.icon(
                      onPressed: () async {
                        setState(() {
                          _actividadSeleccionadaId = null;
                        });
                        await finanzas.obtenerReporteDeudores();
                      },
                      icon: const Icon(Icons.clear, size: 16),
                      label: Text(
                        'Limpiar',
                        style: GoogleFonts.inter(fontSize: 13, fontWeight: FontWeight.bold),
                      ),
                      style: TextButton.styleFrom(
                        foregroundColor: Colors.red,
                        padding: const EdgeInsets.symmetric(horizontal: 8),
                      ),
                    ),
                ],
              ),
            );
          }

          if (index == 2) {
            return Padding(
                padding: const EdgeInsets.symmetric(horizontal: DimensionesApp.paddingEstandar, vertical: 12),
                child: TextField(
                  key: const ValueKey('buscador_alumnos'), // MEJORA: Mantiene el foco estable durante el setState
                  controller: _searchCtrl,
                  enableSuggestions: false,
                  autocorrect: false,
                  onChanged: (val) {
                    setState(() {
                      _searchQuery = val;
                    });
                  },
                  decoration: InputDecoration(
                    hintText: 'Buscar alumno...',
                    prefixIcon: const Icon(Icons.search),
                    suffixIcon: _searchQuery.isNotEmpty
                        ? IconButton(
                        icon: const Icon(Icons.clear),
                        onPressed: () {
                          _searchCtrl.clear();
                          setState(() => _searchQuery = '');
                        }
                    )
                        : null,
                    filled: true,
                    border: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(16),
                      borderSide: BorderSide.none,
                    ),
                  ),
                )
            );
          }

          final alumno = deudoresFiltrados[index - 3];
          final double? deuda = double.tryParse(alumno['deuda'].toString());
          final double montoDeuda = deuda ?? 0.0;
          final esDeudor = montoDeuda > 0;

          final Color colorAvatar = esModoOscuro ? Colors.white : colorPrimarioBase;
          final Color adaptiveTextColor = esModoOscuro ? Colors.white : Colors.black87;

          return Padding(
            padding: const EdgeInsets.symmetric(
              horizontal: DimensionesApp.paddingEstandar,
              vertical: 8,
            ),
            child: RepaintBoundary(
              child: TarjetaPremium(
                usaGradientePrimario: false,
                leftAccentColor: alumno['estado'] == 'Exonerado'
                    ? Colors.purple
                    : (esDeudor ? Colors.red : Colors.green),
                padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 20),
                onTap: () async {
                  if (esAdmin) {
                    await Navigator.push(
                        context,
                        MaterialPageRoute(
                            builder: (context) => RegistroPagos(usuarioPreseleccionado: alumno['id'])
                        )
                    );
                    if (context.mounted) {
                      unawaited(context.read<ControladorFinanzas>().obtenerMetasActividades());
                      unawaited(context.read<ControladorFinanzas>().obtenerReporteDeudores(actividadId: _actividadSeleccionadaId));
                    }
                  } else {
                    // Si no es admin, abrir el historial de pagos del alumno en modo lectura
                    await Navigator.push(
                        context,
                        MaterialPageRoute(
                            builder: (context) => Scaffold(
                              appBar: AppBar(
                                title: Text(
                                  'Pagos: ${alumno['nombre'].toString().toCapitalized()}',
                                  style: const TextStyle(fontSize: 16),
                                ),
                              ),
                              body: VistaDetalleHistorialUsuario(
                                usuarioId: alumno['id'],
                                esVistaPersonal: false,
                              ),
                            )
                        )
                    );
                  }
                },
                child: Row(
                  children: [
                    AvatarUsuario(
                      nombre: alumno['nombre'],
                      fotoUrl: alumno['foto_url'],
                      radius: 26,
                      backgroundColor: colorAvatar.withValues(alpha: 0.1),
                      textColor: colorAvatar,
                    ),
                    const SizedBox(width: 16),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            alumno['nombre'].toString().toCapitalized(),
                            style: TextStyle(
                              fontFamily: 'Inter',
                              fontSize: 16,
                              fontWeight: FontWeight.w700,
                              letterSpacing: -0.5,
                              color: adaptiveTextColor,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Row(
                            children: [
                              Icon(
                                Icons.phone_android,
                                size: 12,
                                color: (alumno['celular'] != null && alumno['celular'].toString().isNotEmpty)
                                    ? (esModoOscuro ? Colors.white54 : Colors.black45)
                                    : Colors.orange.withValues(alpha: 0.8),
                              ),
                              const SizedBox(width: 4),
                              Text(
                                (alumno['celular'] != null && alumno['celular'].toString().isNotEmpty)
                                    ? alumno['celular'].toString()
                                    : 'Sin celular',
                                style: TextStyle(
                                  fontSize: 11,
                                  color: (alumno['celular'] != null && alumno['celular'].toString().isNotEmpty)
                                      ? (esModoOscuro ? Colors.white54 : Colors.black54)
                                      : Colors.orange.withValues(alpha: 0.8),
                                  fontFamily: 'Inter',
                                  fontStyle: (alumno['celular'] != null && alumno['celular'].toString().isNotEmpty)
                                      ? FontStyle.normal
                                      : FontStyle.italic,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          BadgeEstado(
                            texto: alumno['estado'] == 'Exonerado'
                                ? 'Exonerado'
                                : (esDeudor ? 'Debe ${montoDeuda.toSoles()}' : 'Al día'),
                            colorBase: alumno['estado'] == 'Exonerado'
                                ? Colors.purple
                                : (esDeudor ? Colors.red : Colors.green),
                          ),
                        ],
                      ),
                    ),
                    if (esDeudor && esAdmin) ...[
                      Material(
                        color: Colors.green.withValues(alpha: 0.12),
                        shape: const CircleBorder(),
                        child: InkWell(
                          customBorder: const CircleBorder(),
                          onTap: () async {
                            final telefonoRaw = (alumno['celular']?.toString() ?? '').replaceAll(RegExp(r'[^0-9]'), '');
                            if (telefonoRaw.length < 9) {
                              ScaffoldMessenger.of(context).showSnackBar(
                                const SnackBar(content: Text('El integrante no tiene un número válido registrado.')),
                              );
                              return;
                            }
                            final numero = telefonoRaw.length == 9 ? '51$telefonoRaw' : telefonoRaw;
                            final grupoActual = context.read<ControladorGrupo>().grupoActual;
                            final nombreSalon = grupoActual?.nombre ?? 'nuestro salón';
                            final nombreAlu = alumno['nombre_alumno']?.toString() ?? '';
                            final refAlumno = nombreAlu.isNotEmpty ? ' (apoderado de $nombreAlu)' : '';

                            String detalleActividad = '';
                            if (_actividadSeleccionadaId != null) {
                              final metaSel = finanzas.metasActividades.where((m) => m['id'] == _actividadSeleccionadaId);
                              if (metaSel.isNotEmpty) {
                                detalleActividad = ' correspondiente a "${metaSel.first['titulo']}"';
                              }
                            }

                            final tieneQr = (grupoActual?.qrYapeUrl?.isNotEmpty == true) ||
                                (grupoActual?.qrPlinUrl?.isNotEmpty == true);
                            final notaPago = tieneQr
                                ? ' Puedes pagar fácilmente escaneando el QR de Yape/Plin desde la app.'
                                : '';

                            final mensaje = 'Hola ${alumno['nombre']}$refAlumno, te saluda la tesorería de "$nombreSalon". '
                                'Te recordamos amablemente que tienes un saldo pendiente de ${montoDeuda.toSoles()}$detalleActividad.$notaPago '
                                '¡Muchas gracias por tu apoyo!';

                            final uri = Uri.parse('https://wa.me/$numero?text=${Uri.encodeComponent(mensaje)}');
                            try {
                              if (!await launchUrl(uri, mode: LaunchMode.externalApplication)) {
                                if (!context.mounted) return;
                                ScaffoldMessenger.of(context).showSnackBar(
                                  const SnackBar(content: Text('No se pudo abrir WhatsApp.')),
                                );
                              }
                            } catch (_) {
                              if (!context.mounted) return;
                              ScaffoldMessenger.of(context).showSnackBar(
                                const SnackBar(content: Text('No se pudo abrir WhatsApp.')),
                              );
                            }
                          },
                          child: const Padding(
                            padding: EdgeInsets.all(10.0),
                            child: FaIcon(
                              FontAwesomeIcons.whatsapp,
                              color: Colors.green,
                              size: 20,
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                    ],
                    if (esAdmin)
                      Container(
                        padding: const EdgeInsets.all(8),
                        decoration: BoxDecoration(
                          color: esModoOscuro ? Colors.white.withValues(alpha: 0.05) : Colors.black.withValues(alpha: 0.03),
                          shape: BoxShape.circle,
                        ),
                        child: Icon(
                            Icons.arrow_forward_ios,
                            size: 14,
                            color: Theme.of(context).brightness == Brightness.dark
                                ? Colors.white54
                                : Colors.black38
                        ),
                      ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }

  Future<void> _cargarDatosForzado() async {
    final finanzas = context.read<ControladorFinanzas>();
    await Future.wait([
      finanzas.obtenerMetasActividades(),
      finanzas.obtenerReporteDeudores(actividadId: _actividadSeleccionadaId),
    ]);
  }

}

class RegistroPagos extends StatefulWidget {
  final int? usuarioPreseleccionado;
  const RegistroPagos({super.key, this.usuarioPreseleccionado});

  @override
  State<RegistroPagos> createState() => _RegistroPagosState();
}

class _RegistroPagosState extends State<RegistroPagos> {
  final _formKey = GlobalKey<FormState>();
  int? _selectedUsuarioId;
  int? _selectedActividadId;
  final TextEditingController _montoController = TextEditingController();
  String _metodoPagoSeleccionado = 'Efectivo';
  final ValueNotifier<bool> _isLoading = ValueNotifier<bool>(false);
  List<Map<String, dynamic>> _detallePagosUsuario = [];
  XFile? _imagenComprobante;
  final ImagePicker _picker = ImagePicker();

  Future<void> _mostrarSelectorImagen() async {
    await HapticFeedback.lightImpact();
    if (!mounted) return;
    
    unawaited(showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        decoration: BoxDecoration(
          color: Theme.of(context).cardColor,
          borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        ),
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text(
              'Seleccionar Comprobante',
              style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
            ),
            const SizedBox(height: 20),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                _buildBotonOrigen(
                  icon: Icons.camera_alt_rounded,
                  label: 'Cámara',
                  source: ImageSource.camera,
                ),
                _buildBotonOrigen(
                  icon: Icons.photo_library_rounded,
                  label: 'Galería',
                  source: ImageSource.gallery,
                ),
              ],
            ),
          ],
        ),
      ),
    ));
  }

  Widget _buildBotonOrigen({
    required IconData icon,
    required String label,
    required ImageSource source,
  }) {
    return InkWell(
      onTap: () async {
        Navigator.pop(context);
        try {
          final XFile? image = await _picker.pickImage(
            source: source,
            imageQuality: 70,
          );
          if (image != null) {
            setState(() {
              _imagenComprobante = image;
            });
          }
        } catch (e) {
          debugPrint('Error picking image: $e');
        }
      },
      child: Column(
        children: [
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: Theme.of(context).primaryColor.withValues(alpha: 0.1),
              shape: BoxShape.circle,
            ),
            child: Icon(icon, color: Theme.of(context).primaryColor, size: 28),
          ),
          const SizedBox(height: 8),
          Text(label, style: const TextStyle(fontWeight: FontWeight.w500)),
        ],
      ),
    );
  }

  @override
  void initState() {
    super.initState();
    _selectedUsuarioId = widget.usuarioPreseleccionado;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      context.read<ControladorUsuarios>().listarUsuarios();
      context.read<ControladorActividades>().listarActividades();
      if (_selectedUsuarioId != null) {
        _cargarDetallePagosUsuario(_selectedUsuarioId!);
      }
    });
  }

  Future<void> _cargarDetallePagosUsuario(int usuarioId) async {
    try {
      final controlador = context.read<ControladorFinanzas>();
      final detalle = await controlador.obtenerDetallePagosPorActividad(usuarioId);
      if (mounted && _selectedUsuarioId == usuarioId) {
        setState(() {
          _detallePagosUsuario = detalle;
          _recalcularMontoSugerido();
        });
      }
    } catch (e) {
      debugPrint('Error cargando detalle de pagos para sugerencia: $e');
    }
  }

  void _recalcularMontoSugerido() {
    if (_selectedActividadId == null) return;
    final actividades = context.read<ControladorActividades>().actividades;
    final act = actividades.firstWhere((a) => a.id == _selectedActividadId, orElse: () => actividades.first);
    
    double montoSugerido = act.costo;

    if (_selectedUsuarioId != null && _detallePagosUsuario.isNotEmpty) {
      final registroActividad = _detallePagosUsuario.firstWhere(
        (element) => element['actividad_id'] == _selectedActividadId,
        orElse: () => <String, dynamic>{},
      );
      if (registroActividad.isNotEmpty) {
        final double pagado = (registroActividad['total_pagado'] as num? ?? 0.0).toDouble();
        final bool exonerado = registroActividad['exonerado'] ?? false;
        
        if (exonerado) {
          montoSugerido = 0.0;
        } else {
          montoSugerido = act.costo - pagado;
          if (montoSugerido < 0) {
            montoSugerido = 0.0;
          }
        }
      }
    }

    if (montoSugerido > 0 && act.fechaLimite != null && act.multaPorDia > 0) {
      final hoy = DateTime.now();
      final diasAtraso = hoy.difference(act.fechaLimite!).inDays;
      if (diasAtraso > 0) {
        montoSugerido += (diasAtraso * act.multaPorDia);
      }
    }

    _montoController.text = montoSugerido.toStringAsFixed(2);
  }

  @override
  void dispose() {
    _montoController.dispose();
    super.dispose();
  }

  Future<void> _guardarPago() async {
    if (!_formKey.currentState!.validate()) {
      return;
    }

    final monto = double.tryParse(_montoController.text);
    if (monto == null || monto <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Ingrese un monto válido'), backgroundColor: ColoresApp.error),
      );
      return;
    }

    final finanzasCtrl = context.read<ControladorFinanzas>();
    final authCtrl = context.read<ControladorAuth>();
    final usuariosCtrl = context.read<ControladorUsuarios>();

    _isLoading.value = true;

    String? comprobanteUrl;
    if (_imagenComprobante != null) {
      try {
        final bytes = await _imagenComprobante!.readAsBytes();
        final uploadRes = await finanzasCtrl.uploadImage(bytes, _imagenComprobante!.name);
        if (uploadRes['ok'] == true) {
          comprobanteUrl = uploadRes['url'];
        } else {
          _isLoading.value = false;
          if (mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text('Error al subir comprobante: ${uploadRes['msj']}'), backgroundColor: ColoresApp.error),
            );
          }
          return;
        }
      } catch (e) {
        _isLoading.value = false;
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Error de lectura: $e'), backgroundColor: ColoresApp.error),
          );
        }
        return;
      }
    }

    final pago = Pago(
        id: 0,
        usuarioId: _selectedUsuarioId!,
        actividadId: _selectedActividadId!,
        montoPagado: monto,
        fechaPago: DateTime.now(),
        confirmado: true,
        metodoPago: _metodoPagoSeleccionado,
        comprobanteUrl: comprobanteUrl,
    );

    if (authCtrl.usuarioActual == null) {
      _isLoading.value = false;
      return;
    }

    final nombreAlumno = usuariosCtrl.usuarios.firstWhere(
          (u) => u.id == _selectedUsuarioId,
      orElse: () => Usuario(id: 0, nombre: 'Alumno', celular: '', email: '', fotoUrl: '', rol: ''),
    ).nombre;
    final exito = await finanzasCtrl.registrarPago(pago, authCtrl.usuarioActual!, nombreAlumno: nombreAlumno);

    if (mounted) {
      _isLoading.value = false;
      if (exito) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Pago registrado correctamente'), backgroundColor: ColoresApp.exito),
        );
        Navigator.pop(context);
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Error al registrar el pago'), backgroundColor: ColoresApp.error),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final usuarios = context.watch<ControladorUsuarios>().usuarios;
    final actividades = context.watch<ControladorActividades>().actividades;

    return Scaffold(
      appBar: AppBar(title: const Text('Registrar Pago')),
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(DimensionesApp.paddingEstandar),
          child: TarjetaPremium(
            padding: const EdgeInsets.all(24),
            child: Form(
              key: _formKey,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Icon(Icons.payments, size: 60, color: ColoresApp.exito),
                  const SizedBox(height: 16),
                  Text(
                    'Nuevo Ingreso',
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                      fontWeight: FontWeight.bold,
                    ),
                    textAlign: TextAlign.center,
                  ),
                  const SizedBox(height: 8),
                  const Text(
                    'Registra el pago de un alumno a continuación.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: Colors.grey),
                  ),
                  const Divider(height: 30),

                  // Alumno
                  DropdownButtonFormField<int>(
                    decoration: const InputDecoration(
                      labelText: 'Seleccione Alumno *',
                      prefixIcon: Icon(Icons.person),
                    ),
                    isExpanded: true,
                    borderRadius: BorderRadius.circular(16),
                    initialValue: _selectedUsuarioId,
                    items: usuarios.map((Usuario user) {
                      return DropdownMenuItem<int>(
                        value: user.id,
                        child: Row(
                          children: [
                            AvatarUsuario(nombre: user.nombre, radius: 14),
                            const SizedBox(width: 12),
                            Expanded(child: Text(user.nombre, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w500))),
                          ],
                        ),
                      );
                    }).toList(),
                    validator: (value) => value == null ? 'Por favor seleccione un alumno' : null,
                    onChanged: (val) {
                      setState(() {
                        _selectedUsuarioId = val;
                        _detallePagosUsuario = [];
                      });
                      if (val != null) {
                        _cargarDetallePagosUsuario(val);
                      }
                    },
                  ),
                  const SizedBox(height: 16),

                  // Actividad
                  DropdownButtonFormField<int>(
                    decoration: const InputDecoration(
                      labelText: 'Seleccione Actividad *',
                      prefixIcon: Icon(Icons.event_note),
                    ),
                    isExpanded: true,
                    borderRadius: BorderRadius.circular(16),
                    initialValue: _selectedActividadId,
                    items: actividades.map((Actividad act) {
                      return DropdownMenuItem<int>(
                        value: act.id,
                        child: Row(
                          children: [
                            Container(
                              padding: const EdgeInsets.all(6),
                              decoration: BoxDecoration(
                                color: Theme.of(context).primaryColor.withValues(alpha: 0.1),
                                shape: BoxShape.circle,
                              ),
                              child: Icon(Icons.event, size: 16, color: Theme.of(context).primaryColor),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Text('${act.titulo} (${act.costo.toSoles()})', overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w500)),
                            ),
                          ],
                        ),
                      );
                    }).toList(),
                    validator: (value) => value == null ? 'Por favor seleccione una actividad' : null,
                    onChanged: (val) {
                      setState(() {
                        _selectedActividadId = val;
                        if (val != null) {
                          _recalcularMontoSugerido();
                        }
                      });
                    },
                  ),

                  // Banner de multa
                  if (_selectedActividadId != null) ...[
                    Builder(builder: (ctx) {
                      final actSel = actividades.firstWhere((a) => a.id == _selectedActividadId, orElse: () => actividades.first);
                      if (actSel.fechaLimite == null || actSel.multaPorDia <= 0) return const SizedBox.shrink();
                      final hoy = DateTime.now();
                      final diasAtraso = hoy.difference(actSel.fechaLimite!).inDays;
                      if (diasAtraso <= 0) return const SizedBox.shrink();
                      final montoMulta = diasAtraso * actSel.multaPorDia;
                      return Container(
                        margin: const EdgeInsets.symmetric(vertical: 12),
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: Colors.orange.shade50,
                          border: Border.all(color: Colors.orange.shade300),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Row(
                          children: [
                            const Icon(Icons.warning_amber_rounded, color: Colors.orange),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                // MEJORA: Texto aclaratorio actualizado
                                '⚠️ Pago tardío: $diasAtraso días × ${actSel.multaPorDia.toSoles()} = Mora ${montoMulta.toSoles()}\nSe ha sumado al monto inferior automáticamente.',
                                style: const TextStyle(color: Colors.deepOrange, fontSize: 12, height: 1.4),
                              ),
                            ),
                          ],
                        ),
                      );
                    }),
                  ],

                  const SizedBox(height: 16),

                  // Monto
                  TextFormField(
                    controller: _montoController,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    inputFormatters: [
                      FilteringTextInputFormatter.allow(RegExp(r'^\d+\.?\d{0,2}')),
                    ],
                    decoration: const InputDecoration(
                      labelText: 'Monto Recibido (S/) *',
                      hintText: '0.00',
                      prefixText: 'S/ ',
                    ),
                    validator: (value) {
                      if (value == null || value.trim().isEmpty) {
                        return 'Por favor ingresa el monto';
                      }
                      final val = double.tryParse(value);
                      if (val == null || val <= 0) {
                        return 'Ingresa un monto válido mayor a 0';
                      }
                      return null;
                    },
                  ),

                  const SizedBox(height: 16),

                  // Selector de Método de Pago
                  DropdownButtonFormField<String>(
                    decoration: const InputDecoration(
                      labelText: 'Método de Pago',
                      prefixIcon: Icon(Icons.wallet),
                    ),
                    borderRadius: BorderRadius.circular(16),
                    initialValue: _metodoPagoSeleccionado,
                    items: const [
                      DropdownMenuItem(value: 'Efectivo', child: Text('💵  Efectivo', style: TextStyle(fontWeight: FontWeight.w500))),
                      DropdownMenuItem(value: 'Yape', child: Text('📱  Yape / Transferencia', style: TextStyle(fontWeight: FontWeight.w500))),
                    ],
                    onChanged: (val) {
                      if (val != null) setState(() => _metodoPagoSeleccionado = val);
                    },
                  ),

                  // Selector de Comprobante
                  const SizedBox(height: 20),
                  Text(
                    'Comprobante de Pago (Opcional)',
                    style: TextStyle(
                      fontWeight: FontWeight.bold,
                      fontSize: 14,
                      color: Theme.of(context).brightness == Brightness.dark ? Colors.white : Colors.black87,
                    ),
                  ),
                  const SizedBox(height: 8),
                  if (_imagenComprobante == null)
                    OutlinedButton.icon(
                      onPressed: _mostrarSelectorImagen,
                      icon: const Icon(Icons.add_photo_alternate_rounded),
                      label: const Text('Adjuntar foto del comprobante'),
                      style: OutlinedButton.styleFrom(
                        padding: const EdgeInsets.symmetric(vertical: 14),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                    )
                  else
                    Container(
                      padding: const EdgeInsets.all(8),
                      decoration: BoxDecoration(
                        border: Border.all(color: Colors.grey.shade300),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Row(
                        children: [
                          ClipRRect(
                            borderRadius: BorderRadius.circular(8),
                            child: Image.file(
                              File(_imagenComprobante!.path),
                              width: 60,
                              height: 60,
                              fit: BoxFit.cover,
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                const Text(
                                  'Imagen cargada',
                                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                                ),
                                Text(
                                  _imagenComprobante!.name,
                                  style: const TextStyle(color: Colors.grey, fontSize: 11),
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ],
                            ),
                          ),
                          IconButton(
                            icon: const Icon(Icons.delete_rounded, color: Colors.red),
                            onPressed: () {
                              setState(() {
                                _imagenComprobante = null;
                              });
                            },
                          ),
                        ],
                      ),
                    ),

                  const SizedBox(height: 32),

                  ValueListenableBuilder<bool>(
                    valueListenable: _isLoading,
                    builder: (context, isLoading, child) {
                      if (isLoading) {
                        return const Center(child: CircularProgressIndicator());
                      }
                      return BotonGradiente(
                        text: 'REGISTRAR PAGO',
                        icon: Icons.check_circle,
                        onPressed: _guardarPago,
                      );
                    },
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class EditarPago extends StatefulWidget {
  final Map<String, dynamic> pago;

  const EditarPago({super.key, required this.pago});

  @override
  State<EditarPago> createState() => _EditarPagoState();
}

class _EditarPagoState extends State<EditarPago> {
  late TextEditingController _montoCtrl;
  late TextEditingController _descCtrl;
  int? _selectedActividadId;
  List<Map<String, dynamic>> _actividades = [];
  bool _cargandoActividades = false;
  final ValueNotifier<bool> _guardando = ValueNotifier<bool>(false);

  @override
  void initState() {
    super.initState();
    _montoCtrl = TextEditingController(text: (widget.pago['monto'] as num).toDouble().toStringAsFixed(2));
    _descCtrl = TextEditingController(text: widget.pago['descripcion']?.toString() ?? '');
    _selectedActividadId = widget.pago['actividad_id'] as int?;

    String tipoMov = widget.pago['tipo'] ?? 'I';
    if (tipoMov == 'E') {
      _cargarActividades();
    }
  }

  @override
  void dispose() {
    _montoCtrl.dispose();
    _descCtrl.dispose();
    super.dispose();
  }

  Future<void> _cargarActividades() async {
    setState(() => _cargandoActividades = true);
    try {
      final lista = await context.read<ControladorFinanzas>().obtenerActividadesSimplificadas();
      setState(() {
        _actividades = lista;
      });
    } catch (e) {
      debugPrint('Error cargando actividades en diálogo: $e');
    } finally {
      setState(() => _cargandoActividades = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    String tipoMov = widget.pago['tipo'] ?? 'I';
    String etiqTipo = tipoMov == 'I' ? 'Pago' : (tipoMov == 'E' ? 'Gasto' : 'Ingreso Extra');

    final esSuperAdmin = Provider.of<ControladorGrupo>(context, listen: false).esSuperAdminActual;
    
    // Regla de seguridad de 5 minutos
    final DateTime? fechaCreacion = widget.pago['fecha'] as DateTime?;
    bool esEditable = true;
    String? mensajeAlerta;
    
    if (fechaCreacion != null) {
      final diferencia = DateTime.now().difference(fechaCreacion);
      if (diferencia.inMinutes > 5 && !esSuperAdmin) {
        esEditable = false;
        mensajeAlerta = 'Los registros solo pueden ser editados o anulados durante los primeros 5 minutos de su creación por seguridad.';
      }
    }

    return AlertDialog(
      title: Text('Editar $etiqTipo'),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (!esEditable && mensajeAlerta != null) ...[
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: Colors.amber.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: Colors.amber.withValues(alpha: 0.4)),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Icon(Icons.security_rounded, color: Colors.orange, size: 20),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        mensajeAlerta,
                        style: GoogleFonts.inter(
                          fontSize: 12,
                          height: 1.4,
                          fontWeight: FontWeight.w600,
                          color: Colors.orange.shade800,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 16),
            ],
            if (tipoMov == 'I') 
              Text("Concepto: ${widget.pago['descripcion']}", style: const TextStyle(fontSize: 14))
            else
              const SizedBox.shrink(),
            const SizedBox(height: 10),
            TextField(
              controller: _montoCtrl,
              readOnly: !esEditable,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              inputFormatters: [
                FilteringTextInputFormatter.allow(RegExp(r'^\d+\.?\d{0,2}')),
              ],
              decoration: const InputDecoration(
                labelText: 'Monto (S/)',
                border: OutlineInputBorder(),
                prefixText: 'S/ ',
              ),
            ),
            if (tipoMov == 'E' || tipoMov == 'X') ...[
              const SizedBox(height: 12),
              TextField(
                controller: _descCtrl,
                readOnly: !esEditable,
                enableSuggestions: false,
                autocorrect: false,
                decoration: const InputDecoration(
                  labelText: 'Descripción / Concepto',
                  border: OutlineInputBorder(),
                ),
              ),
            ],
            if (tipoMov == 'E') ...[
              const SizedBox(height: 12),
              _cargandoActividades 
                ? const Center(child: Padding(padding: EdgeInsets.all(8.0), child: CircularProgressIndicator()))
                : DropdownButtonFormField<int?>(
                    initialValue: _selectedActividadId,
                    decoration: const InputDecoration(
                      labelText: 'Actividad Destinada',
                      border: OutlineInputBorder(),
                      prefixIcon: Icon(Icons.event),
                    ),
                    isExpanded: true,
                    items: [
                      const DropdownMenuItem<int?>(
                        value: null,
                        child: Text('Gasto General / Ninguna (Caja Safe)'),
                      ),
                      ..._actividades.map((act) => DropdownMenuItem<int?>(
                        value: act['id'] as int?,
                        child: Text(act['titulo'].toString()),
                      )),
                    ],
                    onChanged: !esEditable ? null : (val) {
                      setState(() {
                        _selectedActividadId = val;
                      });
                    },
                  ),
            ],
          ],
        ),
      ),
      actionsAlignment: MainAxisAlignment.spaceBetween,
      actions: [
        ValueListenableBuilder<bool>(
            valueListenable: _guardando,
            builder: (context, guardando, child) {
              return TextButton.icon(
                onPressed: (guardando || !esEditable) ? null : _eliminarPago,
                icon: const Icon(Icons.delete, color: Colors.red, size: 18),
                label: const Text('Anular', style: TextStyle(color: Colors.red)),
              );
            }
        ),
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Cancelar'),
            ),
            ValueListenableBuilder<bool>(
                valueListenable: _guardando,
                builder: (context, guardando, child) {
                  return ElevatedButton(
                    onPressed: (guardando || !esEditable) ? null : _guardarCambios,
                    style: ElevatedButton.styleFrom(backgroundColor: Theme.of(context).primaryColor),
                    child: guardando
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                        : const Text('Guardar', style: TextStyle(color: Colors.white)),
                  );
                }
            ),
          ],
        )
      ],
    );
  }

  Future<void> _eliminarPago() async {
    final auth = context.read<ControladorAuth>();
    final finanzas = context.read<ControladorFinanzas>();

    if (auth.usuarioActual == null) return;

    String tipoMov = widget.pago['tipo'] ?? 'I';
    String etiqTipo = tipoMov == 'I' ? 'Pago' : (tipoMov == 'E' ? 'Gasto' : 'Ingreso Extra');

    final confirmar = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text('¿Anular registro de $etiqTipo?'),
          content: Text(
              tipoMov == 'I'
                  ? 'Esta acción eliminará el registro monetario del sistema permanentemente.\n\nSe enviará una notificación push instantánea al alumno informándole que este pago fue anulado de su estado de cuenta.'
                  : 'Esta acción eliminará el registro de este $etiqTipo del balance financiero y se guardará el rastro en el registro de auditoría. ¿Continuar?'
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Mantener')),
            TextButton(
                onPressed: () => Navigator.pop(ctx, true),
                child: Text('Sí, Anular $etiqTipo', style: const TextStyle(color: Colors.red, fontWeight: FontWeight.bold))
            ),
          ],
        )
    );

    if (confirmar != true) return;

    _guardando.value = true;
    int pagoId = int.tryParse((widget.pago['id_movimiento'] ?? widget.pago['id']).toString()) ?? 0;
    final exito = await finanzas.eliminarMovimiento(tipoMov, pagoId, auth.usuarioActual!);

    if (mounted) {
      _guardando.value = false;
      if (exito) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$etiqTipo anulado correctamente.'), backgroundColor: Colors.green));
        Navigator.pop(context, true);
      } else {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Hubo un error al intentar anular el registro.'), backgroundColor: Colors.red));
      }
    }
  }

  Future<void> _guardarCambios() async {
    final nuevoMonto = double.tryParse(_montoCtrl.text);
    if (nuevoMonto == null || nuevoMonto <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('El monto debe ser válido y mayor a 0'), backgroundColor: Colors.red),
      );
      return;
    }

    _guardando.value = true;

    final auth = context.read<ControladorAuth>();
    final finanzas = context.read<ControladorFinanzas>();

    if (auth.usuarioActual == null) {
      Navigator.pop(context);
      return;
    }

    int pagoId = int.tryParse((widget.pago['id_movimiento'] ?? widget.pago['id']).toString()) ?? 0;
    String tipoMov = widget.pago['tipo'] ?? 'I';

    bool exito = false;
    if (tipoMov == 'E') {
      exito = await finanzas.editarMovimiento(
        tipoMov, 
        pagoId, 
        nuevoMonto, 
        auth.usuarioActual!,
        nuevaDescripcion: _descCtrl.text.trim(),
        nuevaActividadId: _selectedActividadId,
      );
    } else if (tipoMov == 'X') {
      exito = await finanzas.editarMovimiento(
        tipoMov, 
        pagoId, 
        nuevoMonto, 
        auth.usuarioActual!,
        nuevaDescripcion: _descCtrl.text.trim(),
      );
    } else {
      exito = await finanzas.editarMovimiento(tipoMov, pagoId, nuevoMonto, auth.usuarioActual!);
    }

    if (mounted) {
      _guardando.value = false;
      Navigator.pop(context, exito);
    }
  }
}