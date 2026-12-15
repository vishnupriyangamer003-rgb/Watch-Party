import 'package:flutter/material.dart';

/// Design tokens ported directly from docs/design-system.md.
class WpColors {
  WpColors._();

  static const Color bgBase = Color(0xFF0B0E1A);
  static const Color bgFallback = Color(0xD90F121E);

  static const Color orbIndigo = Color(0x596366F1); // 0.35
  static const Color orbViolet = Color(0x47A855F7); // 0.28
  static const Color orbCyan = Color(0x2E22D3EE);   // 0.18

  static const Color glassSubtle = Color(0x0AFFFFFF); // 0.04
  static const Color glass = Color(0x12FFFFFF);       // 0.07
  static const Color glassStrong = Color(0x1FFFFFFF); // 0.12
  static const Color glassBorder = Color(0x1FFFFFFF); // 0.12
  static const Color glassHighlight = Color(0x40FFFFFF); // 0.25

  static const Color textPrimary = Color(0xFFF1F5F9);
  static const Color textMuted = Color(0xA6E2E8F0); // 0.65

  static const Color accent = Color(0xFF818CF8);
  static const Color accentGlow = Color(0x59818CF8); // 0.35
  static const Color success = Color(0xFF34D399);
  static const Color warning = Color(0xFFFBBF24);
  static const Color danger = Color(0xFFF87171);
}

class WpTheme {
  WpTheme._();

  static ThemeData get dark {
    return ThemeData(
      brightness: Brightness.dark,
      scaffoldBackgroundColor: WpColors.bgBase,
      colorScheme: const ColorScheme.dark(
        primary: WpColors.accent,
        secondary: WpColors.accent,
        surface: WpColors.bgBase,
        error: WpColors.danger,
        onPrimary: WpColors.bgBase,
        onSurface: WpColors.textPrimary,
      ),
      textTheme: const TextTheme(
        headlineMedium: TextStyle(
          color: WpColors.textPrimary,
          fontWeight: FontWeight.w700,
          letterSpacing: -0.5,
        ),
        titleLarge: TextStyle(
          color: WpColors.textPrimary,
          fontWeight: FontWeight.w600,
        ),
        bodyMedium: TextStyle(color: WpColors.textPrimary),
        bodySmall: TextStyle(color: WpColors.textMuted),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: WpColors.glassSubtle,
        labelStyle: const TextStyle(color: WpColors.textMuted),
        hintStyle: const TextStyle(color: WpColors.textMuted),
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: WpColors.glassBorder),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: WpColors.accent, width: 1.5),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: WpColors.danger),
        ),
        focusedErrorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: WpColors.danger, width: 1.5),
        ),
      ),
      useMaterial3: true,
    );
  }
}
