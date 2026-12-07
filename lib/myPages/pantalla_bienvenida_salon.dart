import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:google_fonts/google_fonts.dart';
import '../myPagesBack/a_logica_inicio_sesion.dart';
import '../myPagesBack/controlador_grupo.dart';
import '../myPagesBack/b_logica_estado_financiero.dart';
import '../myPagesBack/e_logica_actividades.dart';
import '../myPagesBack/f_logica_perfil.dart';
import '../myPagesTema/b_ui_kit.dart';
import '../myMenu/b_rutas_app.dart';
import 'modal_crear_unirse_grupo.dart';

/// Pantalla de Onboarding Multi-Salón:
/// Se muestra a usuarios nuevos (tesoreros, padres o alumnos) que aún no pertenecen a ningún salón.
class PantallaBienvenidaSalon extends StatelessWidget {
  const PantallaBienvenidaSalon({super.key});

  void _cerrarSesion(BuildContext context) {
    Provider.of<ControladorGrupo>(context, listen: false).limpiarEstado();
    Provider.of<ControladorFinanzas>(context, listen: false).limpiarEstadoCompleto();
    Provider.of<ControladorActividades>(context, listen: false).limpiarEstado();
    Provider.of<ControladorUsuarios>(context, listen: false).limpiarEstado();
    Provider.of<ControladorAuth>(context, listen: false).cerrarSesion();
    Navigator.pushNamedAndRemoveUntil(context, RutasApp.inicioSesion, (route) => false);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final auth = Provider.of<ControladorAuth>(context);
    final primerNombre = (auth.usuarioActual?.nombre ?? 'Bienvenido').split(' ').first;

    return Scaffold(
      backgroundColor: theme.scaffoldBackgroundColor,
      appBar: AppBar(
        title: const Text(
          'Elige tu Salón',
          style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
        ),
        centerTitle: true,
        backgroundColor: theme.primaryColor,
        automaticallyImplyLeading: false,
        actions: [
          IconButton(
            tooltip: 'Cerrar sesión',
            icon: const Icon(Icons.logout_rounded, color: Colors.white),
            onPressed: () => _cerrarSesion(context),
          ),
        ],
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          physics: const BouncingScrollPhysics(),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SizedBox(height: 12),
              Center(
                child: Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    color: theme.primaryColor.withValues(alpha: 0.12),
                    shape: BoxShape.circle,
                  ),
                  child: Icon(
                    Icons.school_rounded,
                    size: 56,
                    color: theme.primaryColor,
                  ),
                ),
              ),
              const SizedBox(height: 20),
              Text(
                '¡Hola, $primerNombre!',
                textAlign: TextAlign.center,
                style: GoogleFonts.poppins(
                  fontSize: 24,
                  fontWeight: FontWeight.w800,
                  color: isDark ? Colors.white : theme.primaryColor,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                'Cada salón funciona de forma privada e independiente. Elige cómo deseas comenzar:',
                textAlign: TextAlign.center,
                style: GoogleFonts.inter(
                  fontSize: 14,
                  height: 1.4,
                  color: isDark ? Colors.white70 : Colors.black54,
                ),
              ),
              const SizedBox(height: 28),

              // OPCIÓN 1: SOY PADRE DE FAMILIA / ALUMNO (UNIRME CON CÓDIGO)
              _TarjetaOnboarding(
                titulo: 'Soy Padre de Familia o Alumno',
                subtitulo: 'Tengo un código de invitación entregado por el tesorero de mi salón.',
                textoBoton: 'INGRESAR CÓDIGO DE SALÓN',
                icono: Icons.qr_code_scanner_rounded,
                colorAcento: Colors.blue.shade700,
                onTap: () {
                  ModalCrearUnirseGrupo.mostrar(
                    context,
                    tabInicial: 1,
                    navegarAlMenuAlCompletar: true,
                  );
                },
              ),

              const SizedBox(height: 18),

              // OPCIÓN 2: SOY TESORERO / DELEGADO (CREAR SALÓN)
              _TarjetaOnboarding(
                titulo: 'Soy Tesorero o Delegado',
                subtitulo: 'Quiero crear un nuevo salón, obtener un código de invitación y administrar cuotas (hasta 50 integrantes).',
                textoBoton: 'CREAR MI SALÓN / TESORERÍA',
                icono: Icons.add_business_rounded,
                colorAcento: Colors.teal.shade700,
                onTap: () {
                  ModalCrearUnirseGrupo.mostrar(
                    context,
                    tabInicial: 0,
                    navegarAlMenuAlCompletar: true,
                  );
                },
              ),

              const SizedBox(height: 28),
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: isDark ? Colors.white.withValues(alpha: 0.05) : Colors.grey.shade100,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Row(
                  children: [
                    Icon(Icons.verified_user_rounded, color: theme.colorScheme.secondary, size: 22),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        'Privacidad garantizada: solo los miembros de tu salón pueden ver sus cuotas, pagos y reportes. Puedes pertenecer a varios salones con la misma cuenta.',
                        style: TextStyle(
                          fontSize: 12,
                          color: isDark ? Colors.white70 : Colors.black54,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _TarjetaOnboarding extends StatelessWidget {
  final String titulo;
  final String subtitulo;
  final String textoBoton;
  final IconData icono;
  final Color colorAcento;
  final VoidCallback onTap;

  const _TarjetaOnboarding({
    required this.titulo,
    required this.subtitulo,
    required this.textoBoton,
    required this.icono,
    required this.colorAcento,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;

    return TarjetaPremium(
      usaGradientePrimario: false,
      esBordeBrillante: true,
      leftAccentColor: colorAcento,
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: colorAcento.withValues(alpha: 0.14),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Icon(icono, color: colorAcento, size: 28),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Text(
                  titulo,
                  style: GoogleFonts.poppins(
                    fontSize: 16,
                    fontWeight: FontWeight.w700,
                    color: isDark ? Colors.white : Colors.black87,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            subtitulo,
            style: TextStyle(
              fontSize: 13,
              height: 1.4,
              color: isDark ? Colors.white70 : Colors.black54,
            ),
          ),
          const SizedBox(height: 16),
          SizedBox(
            width: double.infinity,
            child: ElevatedButton.icon(
              style: ElevatedButton.styleFrom(
                backgroundColor: colorAcento,
                foregroundColor: Colors.white,
                padding: const EdgeInsets.symmetric(vertical: 13),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
              ),
              icon: const Icon(Icons.arrow_forward_rounded, size: 18),
              label: Text(textoBoton, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 13)),
              onPressed: onTap,
            ),
          ),
        ],
      ),
    );
  }
}
