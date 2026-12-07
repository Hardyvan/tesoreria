import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

// =============================================================================
// 1. THEME EXTENSION (SEMÁNTICA FINANCIERA ESTRICTA - REGLA 60-30-10)
//    Los colores semánticos se reservan exclusivamente para dinero y estados.
// =============================================================================
@immutable
class InsoftColors extends ThemeExtension<InsoftColors> {
  final Color? estadoPendiente;
  final Color? estadoPagado;
  final Color? estadoDeudor;
  final Color? kanbanHaciendo;
  final Color? kanbanHecho;

  const InsoftColors({
    required this.estadoPendiente,
    required this.estadoPagado,
    required this.estadoDeudor,
    required this.kanbanHaciendo,
    required this.kanbanHecho,
  });

  @override
  InsoftColors copyWith({
    Color? estadoPendiente,
    Color? estadoPagado,
    Color? estadoDeudor,
    Color? kanbanHaciendo,
    Color? kanbanHecho,
  }) {
    return InsoftColors(
      estadoPendiente: estadoPendiente ?? this.estadoPendiente,
      estadoPagado: estadoPagado ?? this.estadoPagado,
      estadoDeudor: estadoDeudor ?? this.estadoDeudor,
      kanbanHaciendo: kanbanHaciendo ?? this.kanbanHaciendo,
      kanbanHecho: kanbanHecho ?? this.kanbanHecho,
    );
  }

  @override
  InsoftColors lerp(ThemeExtension<InsoftColors>? other, double t) {
    if (other is! InsoftColors) return this;
    return InsoftColors(
      estadoPendiente: Color.lerp(estadoPendiente, other.estadoPendiente, t),
      estadoPagado: Color.lerp(estadoPagado, other.estadoPagado, t),
      estadoDeudor: Color.lerp(estadoDeudor, other.estadoDeudor, t),
      kanbanHaciendo: Color.lerp(kanbanHaciendo, other.kanbanHaciendo, t),
      kanbanHecho: Color.lerp(kanbanHecho, other.kanbanHecho, t),
    );
  }

  // Semántica Fintech limpia (Tailwind Emerald / Amber / Rose-Red)
  static const light = InsoftColors(
    estadoPendiente: Color(0xFFD97706), // Amber 600
    estadoPagado:    Color(0xFF059669), // Emerald 600
    estadoDeudor:    Color(0xFFDC2626), // Red 600
    kanbanHaciendo:  Color(0xFF2563EB), // Blue 600
    kanbanHecho:     Color(0xFF4F46E5), // Indigo 600
  );

  static const dark = InsoftColors(
    estadoPendiente: Color(0xFFFBBF24), // Amber 400
    estadoPagado:    Color(0xFF34D399), // Emerald 400
    estadoDeudor:    Color(0xFFF87171), // Red 400
    kanbanHaciendo:  Color(0xFF60A5FA), // Blue 400
    kanbanHecho:     Color(0xFF818CF8), // Indigo 400
  );
}

// =============================================================================
// 2. TOKENS DE SUPERFICIE 60% NEUTRO (ESTILO STRIPE / LINEAR / APPLE)
// =============================================================================
class AppTokens {
  static const double paddingEstandar = 20.0;

  // 60% Neutro Dominante
  static const Color lightBg = Color(0xFFF7F8FA);       // Alabastro frío limpio
  static const Color lightSurface = Color(0xFFFFFFFF);  // Tarjeta pura blanca
  static const Color lightBorder = Color(0xFFE5E7EB);   // Borde 1px arquitectónico
  static const Color lightInk = Color(0xFF0F172A);      // Slate 900
  static const Color lightMuted = Color(0xFF64748B);    // Slate 500

  static const Color darkBg = Color(0xFF0B1120);        // Midnight profundo
  static const Color darkSurface = Color(0xFF111827);   // Gray 900
  static const Color darkBorder = Color(0xFF1F2937);    // Gray 800
  static const Color darkInk = Color(0xFFF8FAFC);       // Slate 50
  static const Color darkMuted = Color(0xFF94A3B8);     // Slate 400

  static final List<BoxShadow> sombraSuave = [
    BoxShadow(
      color: const Color(0xFF0F172A).withValues(alpha: 0.04),
      blurRadius: 16,
      offset: const Offset(0, 4),
      spreadRadius: -2,
    ),
  ];
}

class DimensionesApp {
  static const double paddingEstandar = AppTokens.paddingEstandar;
  static const double radioMedio = 12.0;
  static const double radioGrande = 16.0;
}

enum AppThemeColor { azul, bosque, morado }

class ColoresApp {
  static const Color error = Color(0xFFDC2626);
  static const Color exito = Color(0xFF059669);
  static const Color textoSecundarioClaro = AppTokens.lightMuted;
  static const Color textoPrimarioOscuro = AppTokens.lightInk;
  static const Color secundario = AppPalettes.defaultSecondary;
  static const Color estadoPendiente = Color(0xFFD97706);

  static const Color superficieClara = AppTokens.lightSurface;
  static const Color superficieOscura = AppTokens.darkSurface;
  static const Color textoOscuro = AppTokens.darkInk;

  static final List<BoxShadow> sombraSuave = AppTokens.sombraSuave;
}

// =============================================================================
// 3. PALETAS EJECUTIVAS 60-30-10 (4 TEMAS CURADOS NIVEL SILICON VALLEY)
// =============================================================================
enum AppStyle { standard, modern, elegant, tech }

class ThemeConfig {
  final Brightness brightness;
  final Color primary;    // 30% Color de Marca Estructural
  final Color secondary;  // 10% Color de Acento para Acciones (CTA)
  final Color background; // 60% Neutro Dominante
  final Color surface;    // Superficie limpia de tarjetas
  final Color onBackground;
  final AppStyle style;

  const ThemeConfig({
    required this.brightness,
    required this.primary,
    required this.secondary,
    required this.background,
    required this.surface,
    required this.onBackground,
    required this.style,
  });

  bool get isDark => brightness == Brightness.dark;
}

class AppPalettes {
  // Generador MaterialColor corregido para Flutter 3.27+ (canales 0.0..1.0 -> 0..255)
  static MaterialColor _createMaterialColor(Color color) {
    final List<double> strengths = <double>[.05];
    final Map<int, Color> swatch = {};
    final int r = (color.r * 255.0).round() & 0xff;
    final int g = (color.g * 255.0).round() & 0xff;
    final int b = (color.b * 255.0).round() & 0xff;

    for (int i = 1; i < 10; i++) {
      strengths.add(0.1 * i);
    }
    for (final strength in strengths) {
      final double ds = 0.5 - strength;
      swatch[(strength * 1000).round()] = Color.fromRGBO(
        (r + ((ds < 0 ? r : (255 - r)) * ds)).round().clamp(0, 255),
        (g + ((ds < 0 ? g : (255 - g)) * ds)).round().clamp(0, 255),
        (b + ((ds < 0 ? b : (255 - b)) * ds)).round().clamp(0, 255),
        1,
      );
    }
    return MaterialColor(color.toARGB32(), swatch);
  }

  // 4 PALETAS EJECUTIVAS FINTECH (30% Marca + 10% Acento Armónico)
  static final MaterialColor azulFintech = _createMaterialColor(const Color(0xFF1E3A8A));      // 1. Azul Fintech (Confianza Bancaria)
  static final MaterialColor esmeraldaFintech = _createMaterialColor(const Color(0xFF0F766E)); // 2. Esmeralda Confianza (Wise / EdTech)
  static final MaterialColor grafitoEjecutivo = _createMaterialColor(const Color(0xFF18181B)); // 3. Grafito Ejecutivo (Linear / Apple)
  static final MaterialColor indigoEscolar = _createMaterialColor(const Color(0xFF3730A3));    // 4. Índigo Escolar (Modern SaaS)

  // Aliases de compatibilidad
  static final MaterialColor insoftBlue = azulFintech;
  static final MaterialColor verdeBosque = esmeraldaFintech;
  static final MaterialColor moradoCosmico = indigoEscolar;
  static final MaterialColor carbonTech = grafitoEjecutivo;

  static const Color defaultPrimary = Color(0xFF1E3A8A);   // 30% Azul Fintech
  static const Color defaultSecondary = Color(0xFF2563EB); // 10% Acento Azul Eléctrico Limpio

  // Lista oficial curada (4 paletas ejecutivas sin ruido neón)
  static final List<Color> coloresDisponibles = [
    azulFintech,
    esmeraldaFintech,
    grafitoEjecutivo,
    indigoEscolar,
  ];

  // Acento del 10% armónico y de alto contraste WCAG AA
  static Color obtenerColorSecundario(Color colorPrimario) {
    final int value = colorPrimario.toARGB32();
    if (value == azulFintech.toARGB32()) return const Color(0xFF2563EB);      // Blue 600
    if (value == esmeraldaFintech.toARGB32()) return const Color(0xFF10B981); // Emerald 500
    if (value == grafitoEjecutivo.toARGB32()) return const Color(0xFF3B82F6); // Blue 500
    if (value == indigoEscolar.toARGB32()) return const Color(0xFF6366F1);    // Indigo 500
    return defaultSecondary;
  }

  // Color auxiliar suave para fondos animados / gráficos
  static Color obtenerColorTerciario(Color colorPrimario) {
    final int value = colorPrimario.toARGB32();
    if (value == azulFintech.toARGB32()) return const Color(0xFF38BDF8);      // Sky 400
    if (value == esmeraldaFintech.toARGB32()) return const Color(0xFF34D399); // Emerald 400
    if (value == grafitoEjecutivo.toARGB32()) return const Color(0xFF6366F1); // Indigo 500
    if (value == indigoEscolar.toARGB32()) return const Color(0xFF818CF8);    // Indigo 400
    return const Color(0xFF38BDF8);
  }

  // 60% Neutro constante y respirable (nunca compite con los datos financieros)
  static Color obtenerFondoCalido(Color colorPrimario) => AppTokens.lightBg;

  static ThemeConfig light({Color primary = defaultPrimary, AppStyle style = AppStyle.standard}) {
    final Color primaryValidado = _normalizarPrimario(primary);
    final Color dynamicSecondary = obtenerColorSecundario(primaryValidado);

    return ThemeConfig(
      brightness: Brightness.light,
      primary: primaryValidado,
      secondary: dynamicSecondary,
      background: AppTokens.lightBg,
      surface: AppTokens.lightSurface,
      onBackground: AppTokens.lightInk,
      style: style,
    );
  }

  static ThemeConfig dark({Color primary = defaultPrimary, AppStyle style = AppStyle.standard}) {
    final Color primaryValidado = _normalizarPrimario(primary);
    final Color dynamicSecondary = obtenerColorSecundario(primaryValidado);

    return ThemeConfig(
      brightness: Brightness.dark,
      primary: primaryValidado,
      secondary: dynamicSecondary,
      background: AppTokens.darkBg,
      surface: AppTokens.darkSurface,
      onBackground: AppTokens.darkInk,
      style: style,
    );
  }

  static Color _normalizarPrimario(Color color) {
    final v = color.toARGB32();
    for (final c in coloresDisponibles) {
      if (c.toARGB32() == v) return c;
    }
    return defaultPrimary;
  }
}

// =============================================================================
// 4. TEMA APP (ARQUITECTURA FINTECH 60-30-10)
// =============================================================================
class TemaApp {
  static ThemeData obtenerTema(ThemeConfig config) {
    final isDark = config.isDark;
    final extensionColores = isDark ? InsoftColors.dark : InsoftColors.light;

    final Color borderSubtle = isDark ? AppTokens.darkBorder : AppTokens.lightBorder;
    final Color textPrimary = isDark ? AppTokens.darkInk : AppTokens.lightInk;
    final Color textMuted = isDark ? AppTokens.darkMuted : AppTokens.lightMuted;

    // En modo oscuro usamos el acento limpio para elementos interactivos, y primary profundo para barras
    final Color primaryAdaptado = isDark ? config.secondary : config.primary;

    BorderRadius borderRadiusGeneral;
    OutlinedBorder shapeBoton;

    switch (config.style) {
      case AppStyle.modern:
        borderRadiusGeneral = BorderRadius.circular(24.0);
        shapeBoton = const StadiumBorder();
        break;
      case AppStyle.elegant:
        borderRadiusGeneral = BorderRadius.circular(6.0);
        shapeBoton = RoundedRectangleBorder(borderRadius: BorderRadius.circular(6.0));
        break;
      case AppStyle.tech:
        borderRadiusGeneral = BorderRadius.circular(10.0);
        shapeBoton = RoundedRectangleBorder(borderRadius: BorderRadius.circular(10.0));
        break;
      case AppStyle.standard:
        borderRadiusGeneral = BorderRadius.circular(14.0);
        shapeBoton = RoundedRectangleBorder(borderRadius: BorderRadius.circular(14.0));
        break;
    }

    const tabular = [FontFeature.tabularFigures()];

    return ThemeData(
      useMaterial3: true,
      brightness: config.brightness,
      primaryColor: config.primary,
      scaffoldBackgroundColor: config.background,
      canvasColor: config.background,
      fontFamily: 'Inter',
      extensions: [extensionColores],

      colorScheme: ColorScheme.fromSeed(
        seedColor: config.primary,
        brightness: config.brightness,
      ).copyWith(
        primary: primaryAdaptado,
        secondary: config.secondary,
        surface: config.surface,
        onSurface: textPrimary,
        error: ColoresApp.error,
        outline: borderSubtle,
        primaryContainer: primaryAdaptado.withValues(alpha: isDark ? 0.18 : 0.08),
        onPrimaryContainer: isDark ? textPrimary : config.primary,
      ),

      cardTheme: CardThemeData(
        color: config.surface,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: borderRadiusGeneral,
          side: BorderSide(color: borderSubtle, width: 1),
        ),
      ),

      textTheme: TextTheme(
        displayLarge: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w800),
        displayMedium: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w800),
        displaySmall: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w700),
        headlineLarge: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w700),
        headlineMedium: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w700),
        headlineSmall: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w700),
        titleLarge: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w700),
        titleMedium: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w600),
        titleSmall: TextStyle(color: textPrimary, fontFeatures: tabular, fontWeight: FontWeight.w600),
        bodyLarge: TextStyle(color: textPrimary, fontFeatures: tabular),
        bodyMedium: TextStyle(color: textPrimary, fontFeatures: tabular),
        bodySmall: TextStyle(color: textMuted, fontFeatures: tabular),
        labelLarge: TextStyle(color: textPrimary, fontWeight: FontWeight.w600),
        labelMedium: TextStyle(color: textMuted, fontWeight: FontWeight.w600),
        labelSmall: TextStyle(color: textMuted),
      ),

      dialogTheme: DialogThemeData(
        backgroundColor: config.surface,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
          side: BorderSide(color: borderSubtle),
        ),
        titleTextStyle: TextStyle(
          fontFamily: 'Poppins',
          fontWeight: FontWeight.w700,
          fontSize: 18,
          color: textPrimary,
        ),
      ),

      textSelectionTheme: TextSelectionThemeData(
        cursorColor: config.secondary,
        selectionColor: config.secondary.withValues(alpha: 0.2),
        selectionHandleColor: config.secondary,
      ),

      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: isDark ? const Color(0xFF0F172A) : Colors.white,
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: borderRadiusGeneral,
          borderSide: BorderSide(color: borderSubtle),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: borderRadiusGeneral,
          borderSide: BorderSide(color: borderSubtle, width: 1),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: borderRadiusGeneral,
          borderSide: BorderSide(color: config.secondary, width: 1.5),
        ),
      ),

      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: config.primary,
          foregroundColor: Colors.white,
          elevation: 0,
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
          shape: shapeBoton,
        ),
      ),

      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: config.secondary,
        foregroundColor: Colors.white,
        elevation: 2,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
      ),

      navigationBarTheme: NavigationBarThemeData(
        elevation: 0,
        height: 68,
        indicatorColor: primaryAdaptado.withValues(alpha: isDark ? 0.2 : 0.12),
        backgroundColor: config.surface,
        iconTheme: WidgetStateProperty.resolveWith((states) {
          if (states.contains(WidgetState.selected)) {
            return IconThemeData(color: primaryAdaptado);
          }
          return IconThemeData(color: textMuted);
        }),
        labelTextStyle: WidgetStateProperty.resolveWith((states) {
          if (states.contains(WidgetState.selected)) {
            return TextStyle(fontWeight: FontWeight.w700, color: primaryAdaptado, fontSize: 12);
          }
          return TextStyle(fontWeight: FontWeight.w500, color: textMuted, fontSize: 12);
        }),
      ),

      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        backgroundColor: isDark ? const Color(0xFF1E293B) : const Color(0xFF0F172A),
        contentTextStyle: const TextStyle(color: Colors.white, fontWeight: FontWeight.w500, fontFamily: 'Inter'),
        elevation: 4,
      ),

      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: config.surface,
        elevation: 0,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.only(
            topLeft: Radius.circular(28),
            topRight: Radius.circular(28),
          ),
        ),
      ),

      dividerTheme: DividerThemeData(
        color: borderSubtle,
        thickness: 1,
        space: 1,
      ),

      appBarTheme: AppBarTheme(
        backgroundColor: config.primary,
        foregroundColor: Colors.white,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: true,
        iconTheme: const IconThemeData(color: Colors.white),
        titleTextStyle: const TextStyle(
          fontFamily: 'Poppins',
          fontWeight: FontWeight.w600,
          fontSize: 17,
          color: Colors.white,
        ),
      ),

      drawerTheme: DrawerThemeData(
        backgroundColor: config.surface,
        elevation: 0,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.only(
            topRight: Radius.circular(24),
            bottomRight: Radius.circular(24),
          ),
        ),
      ),

      listTileTheme: ListTileThemeData(
        iconColor: primaryAdaptado,
        textColor: textPrimary,
        titleTextStyle: TextStyle(fontWeight: FontWeight.w600, fontSize: 14, color: textPrimary),
        subtitleTextStyle: TextStyle(color: textMuted, fontSize: 12),
        contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 2),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );
  }
}

// =============================================================================
// 5. PROVIDER CON PERSISTENCIA
// =============================================================================
class ProveedorTema extends ChangeNotifier {
  ThemeMode _modoTema = ThemeMode.system;
  Color _colorSeleccionado = AppPalettes.defaultPrimary;
  AppStyle _estiloSeleccionado = AppStyle.standard;

  ThemeMode get modoTema => _modoTema;
  Color get colorSeleccionado => _colorSeleccionado;
  AppStyle get estiloSeleccionado => _estiloSeleccionado;
  Color get colorTema => _colorSeleccionado;

  void cambiarColor(AppThemeColor modo) {
    if (modo == AppThemeColor.azul) {
      cambiarColorPrimario(AppPalettes.azulFintech);
    } else if (modo == AppThemeColor.bosque) {
      cambiarColorPrimario(AppPalettes.esmeraldaFintech);
    } else if (modo == AppThemeColor.morado) {
      cambiarColorPrimario(AppPalettes.indigoEscolar);
    }
  }

  ProveedorTema() {
    _cargarPreferencias();
  }

  Future<void> _cargarPreferencias() async {
    final prefs = await SharedPreferences.getInstance();

    final bool? esOscuro = prefs.getBool('esOscuro');
    if (esOscuro != null) _modoTema = esOscuro ? ThemeMode.dark : ThemeMode.light;

    final int? colorValue = prefs.getInt('colorTema');
    if (colorValue != null) {
      _colorSeleccionado = AppPalettes._normalizarPrimario(Color(colorValue));
    }

    final String? estiloNombre = prefs.getString('estiloTema');
    if (estiloNombre != null) {
      _estiloSeleccionado = AppStyle.values.firstWhere(
        (e) => e.name == estiloNombre,
        orElse: () => AppStyle.standard,
      );
    }
    notifyListeners();
  }

  Future<void> _guardarPreferencias() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('esOscuro', _modoTema == ThemeMode.dark);
    await prefs.setInt('colorTema', _colorSeleccionado.toARGB32());
    await prefs.setString('estiloTema', _estiloSeleccionado.name);
  }

  void cambiarTema(bool esOscuro) {
    _modoTema = esOscuro ? ThemeMode.dark : ThemeMode.light;
    _guardarPreferencias();
    notifyListeners();
  }

  void cambiarColorPrimario(Color nuevoColor) {
    _colorSeleccionado = AppPalettes._normalizarPrimario(nuevoColor);
    _guardarPreferencias();
    notifyListeners();
  }

  void cambiarEstilo(AppStyle nuevoEstilo) {
    _estiloSeleccionado = nuevoEstilo;
    _guardarPreferencias();
    notifyListeners();
  }

  ThemeConfig get configActual {
    final bool esOscuro = _modoTema == ThemeMode.dark;
    return esOscuro
        ? AppPalettes.dark(primary: _colorSeleccionado, style: _estiloSeleccionado)
        : AppPalettes.light(primary: _colorSeleccionado, style: _estiloSeleccionado);
  }
}
