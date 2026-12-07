import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:font_awesome_flutter/font_awesome_flutter.dart';
import '../myPagesBack/a_logica_inicio_sesion.dart';
import '../myPagesBack/controlador_grupo.dart';
import '../myPagesBack/b_logica_estado_financiero.dart';
import '../myPagesTema/a_tema.dart';
import '../myPagesTema/b_ui_kit.dart';
import '../myPagesTema/c_formatos.dart';

/// Modal para que Padres de Familia / Alumnos escaneen el QR de Yape o Plin de su salón
/// y envíen su comprobante de pago por WhatsApp al tesorero en 1 toque.
class ModalPagarQr extends StatefulWidget {
  const ModalPagarQr({super.key});

  static Future<void> mostrar(BuildContext context) {
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => const ModalPagarQr(),
    );
  }

  @override
  State<ModalPagarQr> createState() => _ModalPagarQrState();
}

class _ModalPagarQrState extends State<ModalPagarQr> {
  int _metodoSeleccionado = 0; // 0 = Yape, 1 = Plin

  Future<void> _enviarVoucherWhatsApp(BuildContext context) async {
    final grupo = Provider.of<ControladorGrupo>(context, listen: false).grupoActual;
    final auth = Provider.of<ControladorAuth>(context, listen: false);
    final finanzas = Provider.of<ControladorFinanzas>(context, listen: false);

    final rawNumero = (grupo?.whatsappContacto ?? '').replaceAll(RegExp(r'[^0-9]'), '');
    if (rawNumero.isEmpty) {
      ManejadorErrores.mostrarErrorMensaje(
        context,
        'El tesorero de este salón aún no configuró un número de WhatsApp.',
      );
      return;
    }

    final numero = rawNumero.length == 9 ? '51$rawNumero' : rawNumero;
    final nombreUsuario = auth.usuarioActual?.nombre ?? 'Integrante';
    final nombreSalon = grupo?.nombre ?? 'nuestro salón';
    final deuda = finanzas.deudaTotal;
    final montoTexto = deuda > 0 ? ' por ${deuda.toSoles()}' : '';
    final metodoTexto = _metodoSeleccionado == 0 ? 'Yape' : 'Plin';

    final mensaje = 'Hola, soy $nombreUsuario del salón "$nombreSalon". '
        'Adjunto mi comprobante de pago vía $metodoTexto$montoTexto para su verificación. ¡Gracias!';

    final uri = Uri.parse('https://wa.me/$numero?text=${Uri.encodeComponent(mensaje)}');
    try {
      if (!await launchUrl(uri, mode: LaunchMode.externalApplication)) {
        if (context.mounted) {
          ManejadorErrores.mostrarErrorMensaje(context, 'No se pudo abrir WhatsApp.');
        }
      }
    } catch (e) {
      if (context.mounted) {
        ManejadorErrores.mostrarErrorMensaje(context, 'Error al abrir WhatsApp: $e');
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final grupo = Provider.of<ControladorGrupo>(context).grupoActual;
    final finanzas = Provider.of<ControladorFinanzas>(context);

    final tieneYape = grupo?.qrYapeUrl != null && grupo!.qrYapeUrl!.trim().isNotEmpty;
    final tienePlin = grupo?.qrPlinUrl != null && grupo!.qrPlinUrl!.trim().isNotEmpty;
    final whatsapp = grupo?.whatsappContacto ?? '';

    if (_metodoSeleccionado == 0 && !tieneYape && tienePlin) {
      _metodoSeleccionado = 1;
    }

    final String? qrActivoUrl = _metodoSeleccionado == 0 ? grupo?.qrYapeUrl : grupo?.qrPlinUrl;
    final Color colorMetodo = _metodoSeleccionado == 0
        ? const Color(0xFF742284)
        : const Color(0xFF00A8B5);

    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.85,
      ),
      decoration: BoxDecoration(
        color: isDark ? ColoresApp.superficieOscura : ColoresApp.superficieClara,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(28)),
      ),
      child: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(22, 12, 22, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Center(
                child: Container(
                  width: 44,
                  height: 5,
                  decoration: BoxDecoration(
                    color: Colors.grey.withValues(alpha: 0.3),
                    borderRadius: BorderRadius.circular(10),
                  ),
                ),
              ),
              const SizedBox(height: 16),

              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Pagar Cuota del Salón',
                          style: GoogleFonts.poppins(fontSize: 18, fontWeight: FontWeight.w800),
                        ),
                        Text(
                          grupo?.nombre ?? 'Mi Salón',
                          style: TextStyle(fontSize: 12, color: isDark ? Colors.white60 : Colors.black54),
                        ),
                      ],
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => Navigator.pop(context),
                  ),
                ],
              ),

              const SizedBox(height: 14),

              // Resumen de saldo pendiente con números tabulares
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                decoration: BoxDecoration(
                  color: finanzas.deudaTotal > 0
                      ? ColoresApp.error.withValues(alpha: 0.08)
                      : ColoresApp.exito.withValues(alpha: 0.08),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(
                    color: finanzas.deudaTotal > 0
                        ? ColoresApp.error.withValues(alpha: 0.25)
                        : ColoresApp.exito.withValues(alpha: 0.25),
                  ),
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      finanzas.deudaTotal > 0 ? 'Tu saldo pendiente' : 'Estado de cuenta',
                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                    ),
                    Text(
                      finanzas.deudaTotal > 0 ? finanzas.deudaTotal.toSoles() : 'Al día',
                      style: GoogleFonts.poppins(
                        fontSize: 20,
                        fontWeight: FontWeight.w800,
                        fontFeatures: const [FontFeature.tabularFigures()],
                        color: finanzas.deudaTotal > 0 ? ColoresApp.error : ColoresApp.exito,
                      ),
                    ),
                  ],
                ),
              ),

              const SizedBox(height: 16),

              // Selector Yape / Plin si ambos están configurados
              if (tieneYape && tienePlin) ...[
                Row(
                  children: [
                    Expanded(
                      child: ChoiceChip(
                        label: const Center(child: Text('Yape', style: TextStyle(fontWeight: FontWeight.bold))),
                        selected: _metodoSeleccionado == 0,
                        selectedColor: const Color(0xFF742284).withValues(alpha: 0.16),
                        onSelected: (_) => setState(() => _metodoSeleccionado = 0),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: ChoiceChip(
                        label: const Center(child: Text('Plin', style: TextStyle(fontWeight: FontWeight.bold))),
                        selected: _metodoSeleccionado == 1,
                        selectedColor: const Color(0xFF00A8B5).withValues(alpha: 0.16),
                        onSelected: (_) => setState(() => _metodoSeleccionado = 1),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 16),
              ],

              // Vista del QR o aviso elegante si no hay QR subido todavía
              if (tieneYape || tienePlin)
                Container(
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(18),
                    border: Border.all(color: colorMetodo.withValues(alpha: 0.35), width: 1.5),
                  ),
                  child: Column(
                    children: [
                      Text(
                        _metodoSeleccionado == 0 ? 'Escanea con Yape' : 'Escanea con Plin',
                        style: GoogleFonts.poppins(
                          fontWeight: FontWeight.w700,
                          fontSize: 14,
                          color: colorMetodo,
                        ),
                      ),
                      const SizedBox(height: 12),
                      SizedBox(
                        height: 220,
                        child: CachedNetworkImage(
                          imageUrl: qrActivoUrl ?? '',
                          fit: BoxFit.contain,
                          placeholder: (_, _) => const Center(child: CircularProgressIndicator()),
                          errorWidget: (_, _, _) => const Icon(Icons.qr_code_2_rounded, size: 72, color: Colors.grey),
                        ),
                      ),
                    ],
                  ),
                )
              else
                Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    color: isDark ? Colors.white.withValues(alpha: 0.05) : Colors.grey.shade100,
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: Column(
                    children: [
                      Icon(Icons.qr_code_2_rounded, size: 46, color: theme.hintColor),
                      const SizedBox(height: 8),
                      const Text(
                        'QR aún no configurado',
                        style: TextStyle(fontWeight: FontWeight.bold, fontSize: 14),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        'El tesorero puede subir su QR de Yape o Plin desde "Configuración del Salón".',
                        textAlign: TextAlign.center,
                        style: TextStyle(fontSize: 12, color: theme.hintColor),
                      ),
                    ],
                  ),
                ),

              if (whatsapp.isNotEmpty) ...[
                const SizedBox(height: 14),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                  decoration: BoxDecoration(
                    color: isDark ? Colors.white.withValues(alpha: 0.05) : Colors.grey.shade100,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Row(
                        children: [
                          Icon(Icons.phone_android_rounded, size: 18, color: theme.primaryColor),
                          const SizedBox(width: 8),
                          Text(
                            'Celular Tesorero: $whatsapp',
                            style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                          ),
                        ],
                      ),
                      TextButton(
                        onPressed: () {
                          unawaited(Clipboard.setData(ClipboardData(text: whatsapp)));
                          ManejadorErrores.mostrarMensajeExito(context, 'Número copiado');
                        },
                        child: const Text('Copiar'),
                      ),
                    ],
                  ),
                ),
              ],

              const SizedBox(height: 18),

              ElevatedButton.icon(
                style: ElevatedButton.styleFrom(
                  backgroundColor: const Color(0xFF25D366),
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                ),
                icon: const FaIcon(FontAwesomeIcons.whatsapp, size: 18),
                label: const Text(
                  'ENVIAR COMPROBANTE AL TESORERO',
                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 13),
                ),
                onPressed: () => _enviarVoucherWhatsApp(context),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
