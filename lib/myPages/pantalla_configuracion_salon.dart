import 'dart:async';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:image_picker/image_picker.dart';
import 'package:share_plus/share_plus.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../myPagesBack/controlador_grupo.dart';
import '../myPagesTema/a_tema.dart';
import '../myPagesTema/b_ui_kit.dart';
import '../services/api_upload_service.dart';

class PantallaConfiguracionSalon extends StatefulWidget {
  const PantallaConfiguracionSalon({super.key});

  @override
  State<PantallaConfiguracionSalon> createState() => _PantallaConfiguracionSalonState();
}

class _PantallaConfiguracionSalonState extends State<PantallaConfiguracionSalon> {
  final _formKey = GlobalKey<FormState>();
  final _nombreCtrl = TextEditingController();
  final _institucionCtrl = TextEditingController();
  final _gradoCtrl = TextEditingController();
  final _whatsappCtrl = TextEditingController();
  final _sheetUrlCtrl = TextEditingController();

  String? _qrYapeUrl;
  String? _qrPlinUrl;
  bool _guardando = false;
  bool _subiendoYape = false;
  bool _subiendoPlin = false;
  bool _regenerandoCodigo = false;

  @override
  void initState() {
    super.initState();
    final grupo = Provider.of<ControladorGrupo>(context, listen: false).grupoActual;
    if (grupo != null) {
      _nombreCtrl.text = grupo.nombre;
      _institucionCtrl.text = grupo.institucion ?? '';
      _gradoCtrl.text = grupo.gradoSeccion ?? '';
      _whatsappCtrl.text = grupo.whatsappContacto ?? '';
      _sheetUrlCtrl.text = grupo.googleSheetUrl ?? '';
      _qrYapeUrl = grupo.qrYapeUrl;
      _qrPlinUrl = grupo.qrPlinUrl;
    }
  }

  @override
  void dispose() {
    _nombreCtrl.dispose();
    _institucionCtrl.dispose();
    _gradoCtrl.dispose();
    _whatsappCtrl.dispose();
    _sheetUrlCtrl.dispose();
    super.dispose();
  }

  Future<void> _subirQr({required bool esYape}) async {
    final picker = ImagePicker();
    final picked = await picker.pickImage(source: ImageSource.gallery, imageQuality: 85);
    if (picked == null) return;

    setState(() {
      if (esYape) {
        _subiendoYape = true;
      } else {
        _subiendoPlin = true;
      }
    });

    try {
      final res = await ApiUploadService().uploadFile(File(picked.path));
      if (!mounted) return;
      if (res['ok'] == true && res['url'] != null) {
        setState(() {
          if (esYape) {
            _qrYapeUrl = res['url'].toString();
          } else {
            _qrPlinUrl = res['url'].toString();
          }
        });
        ManejadorErrores.mostrarMensajeExito(
          context,
          'QR de ${esYape ? 'Yape' : 'Plin'} cargado. Pulsa Guardar para aplicarlo.',
        );
      } else {
        ManejadorErrores.mostrarErrorMensaje(
          context,
          res['msj']?.toString() ?? 'No se pudo subir la imagen del QR.',
        );
      }
    } catch (e) {
      if (mounted) {
        ManejadorErrores.mostrarErrorMensaje(context, 'Error al subir QR: $e');
      }
    } finally {
      if (mounted) {
        setState(() {
          if (esYape) {
            _subiendoYape = false;
          } else {
            _subiendoPlin = false;
          }
        });
      }
    }
  }

  Future<void> _guardarCambios() async {
    if (_formKey.currentState?.validate() != true) return;

    setState(() => _guardando = true);
    final grupoCtrl = Provider.of<ControladorGrupo>(context, listen: false);
    await HapticFeedback.mediumImpact();

    final res = await grupoCtrl.actualizarGrupoActual(
      nombre: _nombreCtrl.text.trim(),
      institucion: _institucionCtrl.text.trim(),
      gradoSeccion: _gradoCtrl.text.trim(),
      whatsappContacto: _whatsappCtrl.text.trim(),
      qrYapeUrl: _qrYapeUrl ?? '',
      qrPlinUrl: _qrPlinUrl ?? '',
      googleSheetUrl: _sheetUrlCtrl.text.trim(),
    );

    if (!mounted) return;
    setState(() => _guardando = false);

    if (res['ok'] == true) {
      ManejadorErrores.mostrarMensajeExito(context, 'Configuración del salón guardada correctamente.');
    } else {
      ManejadorErrores.mostrarErrorMensaje(context, res['msj']?.toString() ?? 'Error al guardar cambios.');
    }
  }

  Future<void> _regenerarCodigo() async {
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('¿Regenerar código de invitación?'),
        content: const Text(
          'El código anterior dejará de funcionar inmediatamente. Los integrantes actuales permanecerán en el salón sin cambios.',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancelar')),
          ElevatedButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Regenerar'),
          ),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;

    setState(() => _regenerandoCodigo = true);
    final grupoCtrl = Provider.of<ControladorGrupo>(context, listen: false);
    final res = await grupoCtrl.regenerarCodigoActual();
    if (!mounted) return;
    setState(() => _regenerandoCodigo = false);

    if (res['ok'] == true) {
      ManejadorErrores.mostrarMensajeExito(
        context,
        'Nuevo código generado: ${res['codigo_invitacion']}',
      );
    } else {
      ManejadorErrores.mostrarErrorMensaje(
        context,
        res['msj']?.toString() ?? 'No se pudo regenerar el código.',
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final grupoCtrl = Provider.of<ControladorGrupo>(context);
    final grupo = grupoCtrl.grupoActual;

    if (!grupoCtrl.esAdminActual || grupo == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('Configuración del Salón')),
        body: const Center(
          child: Text('Solo los administradores de este salón pueden editar su configuración.'),
        ),
      );
    }

    final progresoCupo = grupo.limiteMiembros > 0
        ? (grupo.totalMiembros / grupo.limiteMiembros).clamp(0.0, 1.0)
        : 0.0;

    return Scaffold(
      backgroundColor: theme.scaffoldBackgroundColor,
      appBar: AppBar(
        title: const Text(
          'Configuración del Salón',
          style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
        ),
        centerTitle: true,
        backgroundColor: theme.primaryColor,
        iconTheme: const IconThemeData(color: Colors.white),
      ),
      body: Form(
        key: _formKey,
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(DimensionesApp.paddingEstandar),
          physics: const BouncingScrollPhysics(),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // 1. TARJETA HERO: CÓDIGO DE INVITACIÓN Y CUPO
              TarjetaPremium(
                usaGradientePrimario: true,
                padding: const EdgeInsets.all(20),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(
                          'CÓDIGO DE INVITACIÓN',
                          style: GoogleFonts.inter(
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 1.2,
                            color: Colors.white70,
                          ),
                        ),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                          decoration: BoxDecoration(
                            color: Colors.white.withValues(alpha: 0.18),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: Text(
                            '${grupo.totalMiembros} / ${grupo.limiteMiembros} cupos',
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 11,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: SelectableText(
                            grupo.codigoInvitacion,
                            style: GoogleFonts.poppins(
                              fontSize: 28,
                              fontWeight: FontWeight.w800,
                              letterSpacing: 2.5,
                              color: Colors.white,
                            ),
                          ),
                        ),
                        IconButton(
                          tooltip: 'Copiar código',
                          icon: const Icon(Icons.copy_rounded, color: Colors.white),
                          onPressed: () {
                            unawaited(Clipboard.setData(ClipboardData(text: grupo.codigoInvitacion)));
                            ManejadorErrores.mostrarMensajeExito(context, 'Código copiado al portapapeles');
                          },
                        ),
                        IconButton(
                          tooltip: 'Compartir invitación',
                          icon: const Icon(Icons.share_rounded, color: Colors.white),
                          onPressed: () {
                            Share.share(
                              '¡Hola! Únete a la tesorería de "${grupo.nombre}" en InSOFT Tesorería con el código: *${grupo.codigoInvitacion}*',
                            );
                          },
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    ClipRRect(
                      borderRadius: BorderRadius.circular(6),
                      child: LinearProgressIndicator(
                        value: progresoCupo,
                        minHeight: 6,
                        backgroundColor: Colors.white24,
                        valueColor: AlwaysStoppedAnimation<Color>(
                          grupo.cupoLleno ? Colors.redAccent : Colors.white,
                        ),
                      ),
                    ),
                    if (grupoCtrl.esSuperAdminActual) ...[
                      const SizedBox(height: 10),
                      Align(
                        alignment: Alignment.centerRight,
                        child: TextButton.icon(
                          style: TextButton.styleFrom(foregroundColor: Colors.white),
                          icon: _regenerandoCodigo
                              ? const SizedBox(
                                  width: 14,
                                  height: 14,
                                  child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                )
                              : const Icon(Icons.refresh_rounded, size: 16),
                          label: const Text('Regenerar código', style: TextStyle(fontSize: 12)),
                          onPressed: _regenerandoCodigo ? null : _regenerarCodigo,
                        ),
                      ),
                    ],
                  ],
                ),
              ),

              const SizedBox(height: 22),

              // 2. DATOS GENERALES DEL SALÓN
              Text(
                'IDENTIDAD Y CONTACTO',
                style: GoogleFonts.inter(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1.0,
                  color: isDark ? Colors.white60 : Colors.black54,
                ),
              ),
              const SizedBox(height: 10),

              TarjetaPremium(
                padding: const EdgeInsets.all(18),
                child: Column(
                  children: [
                    CampoTextoPersonalizado(
                      controller: _nombreCtrl,
                      label: 'Nombre del Salón / Tesorería *',
                      prefixIcon: Icons.school_rounded,
                      textCapitalization: TextCapitalization.words,
                      validator: (v) => (v == null || v.trim().isEmpty) ? 'El nombre es obligatorio' : null,
                    ),
                    const SizedBox(height: 14),
                    CampoTextoPersonalizado(
                      controller: _institucionCtrl,
                      label: 'Colegio / Institución',
                      hint: 'Ej. I.E. San José',
                      prefixIcon: Icons.account_balance_rounded,
                      textCapitalization: TextCapitalization.words,
                    ),
                    const SizedBox(height: 14),
                    CampoTextoPersonalizado(
                      controller: _gradoCtrl,
                      label: 'Grado y Sección',
                      hint: 'Ej. 4to B - Primaria',
                      prefixIcon: Icons.class_rounded,
                      textCapitalization: TextCapitalization.words,
                    ),
                    const SizedBox(height: 14),
                    CampoTextoPersonalizado(
                      controller: _whatsappCtrl,
                      label: 'WhatsApp del Tesorero (consultas y vouchers)',
                      hint: 'Ej. 987654321',
                      prefixIcon: Icons.phone_android_rounded,
                      keyboardType: TextInputType.phone,
                    ),
                  ],
                ),
              ),

              const SizedBox(height: 22),

              // 3. PAGOS DIGITALES: QR YAPE Y QR PLIN
              Text(
                'MEDIOS DE COBRO DIGITALES (YAPE / PLIN)',
                style: GoogleFonts.inter(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1.0,
                  color: isDark ? Colors.white60 : Colors.black54,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                'Los padres de familia podrán ver tu QR desde la app para pagar sus cuotas al instante.',
                style: TextStyle(fontSize: 12, color: isDark ? Colors.white54 : Colors.black54),
              ),
              const SizedBox(height: 10),

              Row(
                children: [
                  Expanded(
                    child: _construirTarjetaQr(
                      titulo: 'QR Yape',
                      color: const Color(0xFF742284),
                      url: _qrYapeUrl,
                      subiendo: _subiendoYape,
                      onSubir: () => _subirQr(esYape: true),
                      onQuitar: () => setState(() => _qrYapeUrl = ''),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: _construirTarjetaQr(
                      titulo: 'QR Plin',
                      color: const Color(0xFF00C2D1),
                      url: _qrPlinUrl,
                      subiendo: _subiendoPlin,
                      onSubir: () => _subirQr(esYape: false),
                      onQuitar: () => setState(() => _qrPlinUrl = ''),
                    ),
                  ),
                ],
              ),

              const SizedBox(height: 22),

              // 4. INTEGRACIÓN GOOGLE SHEETS DEL SALÓN
              Text(
                'SINCRONIZACIÓN GOOGLE SHEETS (OPCIONAL)',
                style: GoogleFonts.inter(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1.0,
                  color: isDark ? Colors.white60 : Colors.black54,
                ),
              ),
              const SizedBox(height: 10),

              TarjetaPremium(
                padding: const EdgeInsets.all(18),
                child: CampoTextoPersonalizado(
                  controller: _sheetUrlCtrl,
                  label: 'URL de Webhook Apps Script de este salón',
                  hint: 'https://script.google.com/macros/s/.../exec',
                  prefixIcon: Icons.table_chart_rounded,
                  keyboardType: TextInputType.url,
                ),
              ),

              const SizedBox(height: 28),

              BotonGradiente(
                text: 'GUARDAR CONFIGURACIÓN',
                icon: Icons.save_rounded,
                isLoading: _guardando,
                onPressed: _guardando ? null : _guardarCambios,
              ),
              const SizedBox(height: 24),
            ],
          ),
        ),
      ),
    );
  }

  Widget _construirTarjetaQr({
    required String titulo,
    required Color color,
    required String? url,
    required bool subiendo,
    required VoidCallback onSubir,
    required VoidCallback onQuitar,
  }) {
    final tieneUrl = url != null && url.trim().isNotEmpty;

    return TarjetaPremium(
      padding: const EdgeInsets.all(12),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Row(
                children: [
                  Icon(Icons.qr_code_2_rounded, color: color, size: 18),
                  const SizedBox(width: 6),
                  Text(
                    titulo,
                    style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: color),
                  ),
                ],
              ),
              if (tieneUrl)
                InkWell(
                  onTap: onQuitar,
                  child: const Icon(Icons.delete_outline_rounded, size: 18, color: Colors.redAccent),
                ),
            ],
          ),
          const SizedBox(height: 10),
          Container(
            height: 120,
            width: double.infinity,
            decoration: BoxDecoration(
              color: color.withValues(alpha: 0.06),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: color.withValues(alpha: 0.2)),
            ),
            child: subiendo
                ? const Center(child: CircularProgressIndicator(strokeWidth: 2))
                : tieneUrl
                    ? ClipRRect(
                        borderRadius: BorderRadius.circular(11),
                        child: CachedNetworkImage(
                          imageUrl: url,
                          fit: BoxFit.contain,
                          placeholder: (_, _) => const Center(child: CircularProgressIndicator(strokeWidth: 2)),
                          errorWidget: (_, _, _) => const Icon(Icons.broken_image_rounded, color: Colors.grey),
                        ),
                      )
                    : Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Icon(Icons.add_photo_alternate_rounded, color: color.withValues(alpha: 0.6), size: 32),
                          const SizedBox(height: 4),
                          Text('Sin QR', style: TextStyle(fontSize: 11, color: color.withValues(alpha: 0.8))),
                        ],
                      ),
          ),
          const SizedBox(height: 10),
          SizedBox(
            width: double.infinity,
            child: OutlinedButton(
              style: OutlinedButton.styleFrom(
                foregroundColor: color,
                side: BorderSide(color: color.withValues(alpha: 0.4)),
                padding: const EdgeInsets.symmetric(vertical: 8),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              onPressed: subiendo ? null : onSubir,
              child: Text(tieneUrl ? 'Cambiar' : 'Subir QR', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
            ),
          ),
        ],
      ),
    );
  }
}
