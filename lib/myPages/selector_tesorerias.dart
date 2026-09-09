import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'package:share_plus/share_plus.dart';
import '../myPagesBack/controlador_grupo.dart';
import '../myPagesBack/modelo_grupo.dart';
import '../myPagesBack/b_logica_estado_financiero.dart';
import '../myPagesBack/e_logica_actividades.dart';
import '../myPagesTema/a_tema.dart';
import '../myPagesTema/b_ui_kit.dart';
import 'modal_crear_unirse_grupo.dart';

class SelectorTesoreriasSheet extends StatelessWidget {
  const SelectorTesoreriasSheet({super.key});

  static Future<void> mostrar(BuildContext context) {
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => const SelectorTesoreriasSheet(),
    );
  }

  IconData _obtenerIconoTipo(String tipo) {
    switch (tipo) {
      case 'salon':
        return Icons.school_rounded;
      case 'deporte':
        return Icons.sports_soccer_rounded;
      case 'vecinos':
        return Icons.apartment_rounded;
      case 'viaje':
        return Icons.flight_takeoff_rounded;
      case 'evento':
        return Icons.celebration_rounded;
      default:
        return Icons.account_balance_wallet_rounded;
    }
  }

  Color _obtenerColorTipo(String tipo) {
    switch (tipo) {
      case 'salon':
        return Colors.indigo;
      case 'deporte':
        return Colors.green;
      case 'vecinos':
        return Colors.teal;
      case 'viaje':
        return Colors.amber.shade800;
      case 'evento':
        return Colors.deepOrange;
      default:
        return Colors.purple;
    }
  }

  void _compartirInvitacion(BuildContext context, GrupoTesoreria grupo) {
    final mensaje = '¡Hola! Te invito a unirte a nuestra tesorería "${grupo.nombre}".\n\n'
        'Descarga la app InSOFT Tesorería y únete con nuestro código de invitación:\n'
        '👉 *${grupo.codigoInvitacion}*\n\n'
        'Desde la app podrás ver los balances en tiempo real, tus cuotas y pagos.';
    
    Share.share(mensaje, subject: 'Invitación a ${grupo.nombre}');
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final grupoCtrl = Provider.of<ControladorGrupo>(context);
    final finanzasCtrl = Provider.of<ControladorFinanzas>(context, listen: false);
    final actividadesCtrl = Provider.of<ControladorActividades>(context, listen: false);

    final misGrupos = grupoCtrl.misGrupos;
    final grupoActivo = grupoCtrl.grupoActual;

    return Container(
      constraints: BoxConstraints(
        maxHeight: MediaQuery.of(context).size.height * 0.75,
      ),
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
          mainAxisSize: MainAxisSize.min,
          children: [
            const SizedBox(height: 12),
            // Tirador
            Container(
              width: 44,
              height: 5,
              decoration: BoxDecoration(
                color: Colors.grey.withValues(alpha: 0.3),
                borderRadius: BorderRadius.circular(10),
              ),
            ),
            const SizedBox(height: 16),

            // Encabezado
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Mis Tesorerías',
                        style: theme.textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.w800,
                          fontSize: 19,
                        ),
                      ),
                      const SizedBox(height: 2),
                      Text(
                        'Selecciona una para ver sus finanzas o crea una nueva',
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: isDark ? Colors.white60 : Colors.black54,
                          fontSize: 11,
                        ),
                      ),
                    ],
                  ),
                  IconButton(
                    icon: const Icon(Icons.close_rounded),
                    onPressed: () => Navigator.pop(context),
                  ),
                ],
              ),
            ),

            const SizedBox(height: 10),
            const Divider(),

            // Lista de Tesorerías
            Flexible(
              child: misGrupos.isEmpty
                  ? const Padding(
                      padding: EdgeInsets.all(32),
                      child: Text('No perteneces a ninguna tesorería todavía.'),
                    )
                  : ListView.builder(
                      shrinkWrap: true,
                      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                      itemCount: misGrupos.length,
                      itemBuilder: (context, index) {
                        final g = misGrupos[index];
                        final esActivo = g.id == grupoActivo?.id;
                        final colorTipo = _obtenerColorTipo(g.tipo);

                        return Padding(
                          padding: const EdgeInsets.only(bottom: 8),
                          child: InkWell(
                            onTap: () async {
                              await HapticFeedback.lightImpact();
                              await grupoCtrl.cambiarGrupoActivo(g);
                              finanzasCtrl.invalidarCache();
                              await actividadesCtrl.listarActividades();
                              if (context.mounted) {
                                Navigator.pop(context);
                                ManejadorErrores.mostrarMensajeExito(
                                  context,
                                  'Cambiado a: ${g.nombre}',
                                );
                              }
                            },
                            borderRadius: BorderRadius.circular(16),
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                              decoration: BoxDecoration(
                                color: esActivo
                                    ? colorTipo.withValues(alpha: 0.12)
                                    : (isDark ? Colors.white.withValues(alpha: 0.04) : Colors.grey.shade50),
                                borderRadius: BorderRadius.circular(16),
                                border: Border.all(
                                  color: esActivo ? colorTipo : Colors.grey.withValues(alpha: 0.15),
                                  width: esActivo ? 2 : 1,
                                ),
                              ),
                              child: Row(
                                children: [
                                  // Icono del tipo
                                  Container(
                                    padding: const EdgeInsets.all(10),
                                    decoration: BoxDecoration(
                                      color: colorTipo.withValues(alpha: 0.2),
                                      borderRadius: BorderRadius.circular(12),
                                    ),
                                    child: Icon(_obtenerIconoTipo(g.tipo), color: colorTipo, size: 24),
                                  ),
                                  const SizedBox(width: 14),

                                  // Datos del grupo
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          g.nombre,
                                          style: TextStyle(
                                            fontWeight: FontWeight.bold,
                                            fontSize: 14,
                                            color: esActivo
                                                ? colorTipo
                                                : (isDark ? Colors.white : Colors.black87),
                                          ),
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                        const SizedBox(height: 3),
                                        Row(
                                          children: [
                                            Text(
                                              'Código: ${g.codigoInvitacion}',
                                              style: TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.w600,
                                                color: isDark ? Colors.white70 : Colors.black54,
                                              ),
                                            ),
                                            const SizedBox(width: 8),
                                            Container(
                                              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
                                              decoration: BoxDecoration(
                                                color: g.esAdmin
                                                    ? Colors.amber.withValues(alpha: 0.2)
                                                    : Colors.blue.withValues(alpha: 0.15),
                                                borderRadius: BorderRadius.circular(6),
                                              ),
                                              child: Text(
                                                g.miRol,
                                                style: TextStyle(
                                                  fontSize: 9,
                                                  fontWeight: FontWeight.bold,
                                                  color: g.esAdmin ? Colors.amber.shade900 : Colors.blue.shade700,
                                                ),
                                              ),
                                            ),
                                          ],
                                        ),
                                      ],
                                    ),
                                  ),

                                  // Botón compartir invitación
                                  IconButton(
                                    icon: const Icon(Icons.share_rounded, size: 20, color: Colors.green),
                                    tooltip: 'Compartir código por WhatsApp',
                                    onPressed: () => _compartirInvitacion(context, g),
                                  ),

                                  // Checkmark si es activo
                                  if (esActivo)
                                    Icon(Icons.check_circle_rounded, color: colorTipo, size: 22),
                                ],
                              ),
                            ),
                          ),
                        );
                      },
                    ),
            ),

            const Divider(),

            // Botones de Acción Rápida (Crear / Unirse)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 16),
              child: Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        padding: const EdgeInsets.symmetric(vertical: 12),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      icon: const Icon(Icons.group_add_rounded, size: 18),
                      label: const Text('Unirme', style: TextStyle(fontWeight: FontWeight.bold)),
                      onPressed: () {
                        Navigator.pop(context);
                        ModalCrearUnirseGrupo.mostrar(context, tabInicial: 1);
                      },
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: ElevatedButton.icon(
                      style: ElevatedButton.styleFrom(
                        backgroundColor: theme.colorScheme.primary,
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(vertical: 12),
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                      ),
                      icon: const Icon(Icons.add_rounded, size: 18),
                      label: const Text('Crear Nueva', style: TextStyle(fontWeight: FontWeight.bold)),
                      onPressed: () {
                        Navigator.pop(context);
                        ModalCrearUnirseGrupo.mostrar(context, tabInicial: 0);
                      },
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
