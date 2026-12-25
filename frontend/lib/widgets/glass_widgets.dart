import 'dart:ui';

import 'package:flutter/material.dart';

import '../theme/wp_theme.dart';

enum GlassTier { subtle, medium, strong }

class ThemeToggleButton extends StatelessWidget {
  const ThemeToggleButton({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<ThemeMode>(
      valueListenable: wpThemeMode,
      builder: (context, mode, _) {
        final isDark = mode == ThemeMode.dark;
        return IconButton(
          key: const Key('theme_toggle_btn'),
          tooltip: isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode',
          icon: Icon(
            isDark ? Icons.light_mode_rounded : Icons.dark_mode_rounded,
            color: isDark ? WpColors.warning : WpColors.accentLight,
          ),
          onPressed: () {
            wpThemeMode.value = isDark ? ThemeMode.light : ThemeMode.dark;
          },
        );
      },
    );
  }
}

/// Deep navy canvas with 3 fixed ambient glow orbs (docs/design-system.md §1).
class AmbientBackground extends StatelessWidget {
  const AmbientBackground({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final isLight = Theme.of(context).brightness == Brightness.light;
    return Container(
      color: isLight ? WpColors.bgBaseLight : WpColors.bgBase,
      child: Stack(
        fit: StackFit.expand,
        children: [
          const IgnorePointer(
            child: Stack(
              children: [
                Positioned(
                  top: -110,
                  left: -90,
                  child: _GlowOrb(size: 320, color: WpColors.orbIndigo),
                ),
                Positioned(
                  top: 180,
                  right: -120,
                  child: _GlowOrb(size: 340, color: WpColors.orbViolet),
                ),
                Positioned(
                  bottom: -120,
                  left: 60,
                  child: _GlowOrb(size: 300, color: WpColors.orbCyan),
                ),
              ],
            ),
          ),
          SafeArea(child: child),
        ],
      ),
    );
  }
}

class _GlowOrb extends StatelessWidget {
  const _GlowOrb({required this.size, required this.color});

  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        gradient: RadialGradient(
          colors: [color, color.withValues(alpha: 0)],
        ),
      ),
    );
  }
}

/// Frosted-glass panel with 1px light border and subtle inner highlight.
class GlassCard extends StatelessWidget {
  const GlassCard({
    super.key,
    required this.child,
    this.tier = GlassTier.medium,
    this.padding = const EdgeInsets.all(20),
    this.borderRadius = 20,
  });

  final Widget child;
  final GlassTier tier;
  final EdgeInsetsGeometry padding;
  final double borderRadius;

  @override
  Widget build(BuildContext context) {
    final isLight = Theme.of(context).brightness == Brightness.light;
    final (Color fill, double blur) = switch (tier) {
      GlassTier.subtle => (
          isLight ? WpColors.glassSubtleLight : WpColors.glassSubtle,
          8.0
        ),
      GlassTier.medium => (isLight ? WpColors.glassLight : WpColors.glass, 16.0),
      GlassTier.strong => (
          isLight ? WpColors.glassStrongLight : WpColors.glassStrong,
          24.0
        ),
    };

    return ClipRRect(
      borderRadius: BorderRadius.circular(borderRadius),
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: blur, sigmaY: blur),
        child: Container(
          padding: padding,
          decoration: BoxDecoration(
            color: fill,
            borderRadius: BorderRadius.circular(borderRadius),
            border: Border.all(
              color: isLight ? WpColors.glassBorderLight : WpColors.glassBorder,
            ),
            boxShadow: [
              BoxShadow(
                color: isLight ? const Color(0x140F172A) : const Color(0x59000000),
                blurRadius: 32,
                offset: const Offset(0, 8),
              ),
            ],
          ),
          child: child,
        ),
      ),
    );
  }
}

class GlassButton extends StatelessWidget {
  const GlassButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.isLoading = false,
    this.isPrimary = true,
    this.icon,
  });

  final String label;
  final VoidCallback? onPressed;
  final bool isLoading;
  final bool isPrimary;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final isLight = Theme.of(context).brightness == Brightness.light;
    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(999),
        gradient: isPrimary && onPressed != null
            ? const LinearGradient(
                colors: [Color(0xFF6366F1), Color(0xFF8B5CF6)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              )
            : null,
        boxShadow: isPrimary && onPressed != null
            ? const [
                BoxShadow(
                  color: WpColors.accentGlow,
                  blurRadius: 20,
                  spreadRadius: 0,
                ),
              ]
            : null,
      ),
      child: ElevatedButton(
        onPressed: isLoading ? null : onPressed,
        style: ElevatedButton.styleFrom(
          backgroundColor: isPrimary
              ? Colors.transparent
              : (isLight ? WpColors.glassStrongLight : WpColors.glassStrong),
          shadowColor: Colors.transparent,
          foregroundColor: isPrimary
              ? Colors.white
              : (isLight ? WpColors.textPrimaryLight : WpColors.textPrimary),
          padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 14),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(999),
            side: isPrimary
                ? BorderSide.none
                : BorderSide(
                    color: isLight
                        ? WpColors.glassBorderLight
                        : WpColors.glassBorder,
                  ),
          ),
          elevation: 0,
        ),
        child: isLoading
            ? const SizedBox(
                width: 18,
                height: 18,
                child: CircularProgressIndicator(strokeWidth: 2),
              )
            : Row(
                mainAxisSize: MainAxisSize.min,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  if (icon != null) ...[
                    Icon(icon, size: 18),
                    const SizedBox(width: 8),
                  ],
                  Flexible(
                    child: Text(
                      label,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}
