import 'package:flutter/material.dart';

import '../state/admin_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';

class AdminScreen extends StatefulWidget {
  const AdminScreen({super.key, required this.adminState});

  final AdminState adminState;

  @override
  State<AdminScreen> createState() => _AdminScreenState();
}

class _AdminScreenState extends State<AdminScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.adminState.loadAll();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: AmbientBackground(
        child: ListenableBuilder(
          listenable: widget.adminState,
          builder: (context, _) {
            final state = widget.adminState;
            final ov = state.overview;
            final usersOv = ov?['users'] as Map<String, dynamic>?;
            final roomsOv = ov?['rooms'] as Map<String, dynamic>?;
            final storageOv = ov?['storage'] as Map<String, dynamic>?;

            return Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(8, 10, 16, 6),
                  child: Row(
                    children: [
                      IconButton(
                        onPressed: () => Navigator.of(context).pop(),
                        icon: const Icon(Icons.arrow_back_rounded),
                      ),
                      Expanded(
                        child: Text(
                          'Admin Dashboard',
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                      ),
                      IconButton(
                        onPressed: state.loadAll,
                        icon: const Icon(Icons.refresh_rounded),
                      ),
                    ],
                  ),
                ),
                Expanded(
                  child: ListView(
                    padding: const EdgeInsets.all(20),
                    children: [
                      GlassCard(
                        tier: GlassTier.strong,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('System Overview',
                                style: Theme.of(context).textTheme.titleLarge),
                            const SizedBox(height: 12),
                            Wrap(
                              spacing: 10,
                              runSpacing: 10,
                              children: [
                                _KpiChip(
                                  label: 'Users',
                                  value: '${usersOv?['total'] ?? 0}',
                                ),
                                _KpiChip(
                                  label: 'Active Rooms',
                                  value: '${roomsOv?['active'] ?? 0}',
                                ),
                                _KpiChip(
                                  label: 'Storage Gate',
                                  value: '${storageOv?['status'] ?? 'pending'}',
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Cloud Storage Providers',
                                style: Theme.of(context).textTheme.titleLarge),
                            const SizedBox(height: 10),
                            for (final sp in state.storageProviders)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 12, vertical: 8),
                                  borderRadius: 12,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              sp.displayLabel,
                                              style: const TextStyle(fontWeight: FontWeight.w600),
                                            ),
                                            Text(
                                              '${sp.isPrimary ? "Primary · " : ""}'
                                              '${sp.hasCredentials ? "Credentials set" : "No credentials"}',
                                              style: Theme.of(context).textTheme.bodySmall,
                                            ),
                                          ],
                                        ),
                                      ),
                                      if (sp.isEnabled && !sp.isPrimary)
                                        TextButton(
                                          key: Key('primary_${sp.provider}'),
                                          onPressed: () => state.toggleStorageProvider(
                                            sp.provider,
                                            isPrimary: true,
                                          ),
                                          child: const Text('Set Primary'),
                                        ),
                                      Switch(
                                        key: Key('switch_${sp.provider}'),
                                        value: sp.isEnabled,
                                        activeThumbColor: WpColors.accent,
                                        onChanged: (val) => state.toggleStorageProvider(
                                          sp.provider,
                                          isEnabled: val,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Rooms (${state.rooms.length})',
                                style: Theme.of(context).textTheme.titleLarge),
                            const SizedBox(height: 10),
                            for (final r in state.rooms)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 12, vertical: 8),
                                  borderRadius: 12,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          '${r.name} (${r.status}) · ${r.memberCount} members',
                                        ),
                                      ),
                                      if (r.status == 'active')
                                        TextButton(
                                          onPressed: () => state.closeRoom(r.id),
                                          child: const Text('Close',
                                              style: TextStyle(color: WpColors.danger)),
                                        ),
                                    ],
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Audit Logs (${state.auditLogs.length})',
                                style: Theme.of(context).textTheme.titleLarge),
                            const SizedBox(height: 10),
                            for (final log in state.auditLogs)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 12, vertical: 8),
                                  borderRadius: 12,
                                  child: Text(
                                    '${log.action} · ${log.targetType}#${log.targetId ?? '-'} '
                                    'by ${log.actorUsername ?? 'system'}',
                                    style: Theme.of(context).textTheme.bodySmall,
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                      if (state.auth.user?.role == 'super_admin') ...[
                        const SizedBox(height: 16),
                        GlassCard(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text('Environment Mode (${state.appMode ?? 'local_testing'})',
                                  style: Theme.of(context).textTheme.titleLarge),
                              const SizedBox(height: 10),
                              Wrap(
                                spacing: 8,
                                runSpacing: 8,
                                children: [
                                  for (final m in const [
                                    'local_testing',
                                    'live_production',
                                    'maintenance',
                                  ])
                                    GlassButton(
                                      label: m,
                                      isPrimary: state.appMode == m,
                                      onPressed: () => state.setEnvironmentMode(
                                        m,
                                        confirmed: m == 'live_production',
                                      ),
                                    ),
                                ],
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 16),
                        GlassCard(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text('Feature Flags (${state.features.length})',
                                  style: Theme.of(context).textTheme.titleLarge),
                              const SizedBox(height: 8),
                              for (final f in state.features)
                                SwitchListTile(
                                  dense: true,
                                  title: Text((f['name'] as String?) ?? (f['key'] as String)),
                                  subtitle: Text((f['description'] as String?) ?? ''),
                                  value: (f['is_enabled'] as bool?) ?? true,
                                  onChanged: (val) =>
                                      state.toggleFeature(f['key'] as String, val),
                                ),
                            ],
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class _KpiChip extends StatelessWidget {
  const _KpiChip({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return GlassCard(
      tier: GlassTier.subtle,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
      borderRadius: 14,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 2),
          Text(value,
              style: const TextStyle(fontWeight: FontWeight.w700, color: WpColors.accent)),
        ],
      ),
    );
  }
}
