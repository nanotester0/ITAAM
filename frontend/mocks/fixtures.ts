export interface MockAsset {
  readonly id: string;
  readonly name: string;
  readonly asset_type: 'network_device' | 'server' | 'cloud_account' | 'application';
  readonly environment: 'production' | 'staging' | 'development';
  readonly host_address: string | null;
  readonly tags: readonly string[];
  readonly credential_count: number;
  readonly is_assigned_to_viewer: boolean;
}

export interface MockCredential {
  readonly credential_id: string;
  readonly asset_id: string;
  readonly label: string;
  readonly credential_type: 'password' | 'api_key' | 'ssh_private_key' | 'certificate';
  readonly username_hint: string | null;
  readonly is_single_line: boolean;
  readonly rotated_at: string | null;
  readonly expires_at: string | null;
  readonly secret: string;
}

export const AUTO_HIDE_SECONDS = 30;

export const SESSION_IDLE_TIMEOUT_SECONDS = 900;

export const SESSION_ABSOLUTE_LIFETIME_SECONDS = 28_800;

export const DEMO_USER = {
  id: '0192f0c1-0000-7000-8000-00000000a001',
  username: 'a.rahimi',
  display_name: 'Ava Rahimi',
  email: 'ava.rahimi@example.org',
  status: 'active',
  roles: ['administrator'],
  preferred_locale: 'en',
  is_mfa_enforced: true,
} as const;

export const DEMO_PERMISSIONS = [
  'identity.user.manage',
  'identity.role.manage',
  'asset.create',
  'asset.update',
  'asset.delete',
  'asset.metadata.view',
  'vault.credential.reveal',
  'vault.credential.reveal_any',
  'vault.credential.copy',
  'audit.log.view',
  'audit.log.export',
  'system.settings.manage',
  'i18n.locale.manage',
] as const;

export const ASSETS: readonly MockAsset[] = [
  {
    id: 'a1000000-0000-7000-8000-000000000001',
    name: 'core-sw-01 · Distribution Switch',
    asset_type: 'network_device',
    environment: 'production',
    host_address: '10.20.0.2',
    tags: ['network', 'datacentre-a'],
    credential_count: 2,
    is_assigned_to_viewer: true,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000002',
    name: 'edge-fw-01 · Perimeter Firewall',
    asset_type: 'network_device',
    environment: 'production',
    host_address: '10.20.0.1',
    tags: ['network', 'security'],
    credential_count: 1,
    is_assigned_to_viewer: false,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000003',
    name: 'app-db-primary · PostgreSQL 16',
    asset_type: 'server',
    environment: 'production',
    host_address: '10.40.12.8',
    tags: ['database', 'tier-1'],
    credential_count: 2,
    is_assigned_to_viewer: true,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000004',
    name: 'aws-prod · Root Billing Console',
    asset_type: 'cloud_account',
    environment: 'production',
    host_address: null,
    tags: ['cloud', 'restricted'],
    credential_count: 1,
    is_assigned_to_viewer: false,
  },
  {
    id: 'a1000000-0000-7000-8000-000000000005',
    name: 'grafana-stage · Observability',
    asset_type: 'application',
    environment: 'staging',
    host_address: '10.60.4.20',
    tags: ['monitoring'],
    credential_count: 1,
    is_assigned_to_viewer: true,
  },
];

export const CREDENTIALS: readonly MockCredential[] = [
  {
    credential_id: 'c1000000-0000-7000-8000-000000000001',
    asset_id: 'a1000000-0000-7000-8000-000000000001',
    label: 'Console — enable secret',
    credential_type: 'password',
    username_hint: 'netadmin',
    is_single_line: true,
    rotated_at: '2026-05-14T09:12:00Z',
    expires_at: null,
    secret: 'Tr0ub4dor&3-Core-Switch',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000002',
    asset_id: 'a1000000-0000-7000-8000-000000000001',
    label: 'SNMPv3 auth key',
    credential_type: 'api_key',
    username_hint: 'snmp-monitor',
    is_single_line: true,
    rotated_at: null,
    expires_at: null,
    secret: 'k7Qx-9fLp-2WvE-8sNz-4mHc',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000003',
    asset_id: 'a1000000-0000-7000-8000-000000000002',
    label: 'Admin console',
    credential_type: 'password',
    username_hint: 'fwadmin',
    is_single_line: true,
    rotated_at: '2026-07-02T16:40:00Z',
    expires_at: null,
    secret: 'Perimeter!Guard-2026',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000004',
    asset_id: 'a1000000-0000-7000-8000-000000000003',
    label: 'postgres superuser',
    credential_type: 'password',
    username_hint: 'postgres',
    is_single_line: true,
    rotated_at: '2026-08-01T11:05:00Z',
    expires_at: null,
    secret: 'pg-S7r0ng-Pa55w0rd-primary',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000005',
    asset_id: 'a1000000-0000-7000-8000-000000000003',
    label: 'Backup agent SSH key',
    credential_type: 'ssh_private_key',
    username_hint: 'backup-agent',
    is_single_line: false,
    rotated_at: '2026-03-19T08:00:00Z',
    expires_at: '2027-03-19T08:00:00Z',
    secret:
      '-----BEGIN OPENSSH PRIVATE KEY-----\\nb3BlbnNzaC1rZXktdjEAAAAABG5vbmUAAAAEbm9uZQAAAAAAAAABAAABlwAAAAdzc2gtcn\\nNhAAAAAwEAAQAAAYEAwQ3mR2xK9pLbN4vZ8tHcY6sJ1fXeD5aQwUvB0nMkT7iOgP2yRlZc\\n(truncated demonstration material — not a real key)\\n-----END OPENSSH PRIVATE KEY-----',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000006',
    asset_id: 'a1000000-0000-7000-8000-000000000004',
    label: 'Root account password',
    credential_type: 'password',
    username_hint: 'aws-root@example.org',
    is_single_line: true,
    rotated_at: '2026-01-08T13:22:00Z',
    expires_at: null,
    secret: 'r00t-Ac[ount-Br3ak-Gl4ss',
  },
  {
    credential_id: 'c1000000-0000-7000-8000-000000000007',
    asset_id: 'a1000000-0000-7000-8000-000000000005',
    label: 'Admin API token',
    credential_type: 'api_key',
    username_hint: 'svc-grafana',
    is_single_line: true,
    rotated_at: '2026-06-30T07:45:00Z',
    expires_at: null,
    secret: 'glsa_9QmXk2LpZ7vRt4Nc8BwE1sYhJd3Ff6Ga',
  },
];

export const ROLES = [
  {
    slug: 'administrator',
    is_system: true,
    permissions: DEMO_PERMISSIONS,
  },
  {
    slug: 'password_user',
    is_system: true,
    permissions: ['asset.metadata.view', 'vault.credential.reveal', 'vault.credential.copy'],
  },
  {
    slug: 'auditor',
    is_system: true,
    permissions: ['asset.metadata.view', 'audit.log.view', 'audit.log.export'],
  },
] as const;

export const GROUPS = [
  { id: 'g1000000-0000-7000-8000-000000000001', name: 'Network operations', member_count: 6 },
  { id: 'g1000000-0000-7000-8000-000000000002', name: 'Database administrators', member_count: 3 },
] as const;

export const LOCALES = [
  { code: 'en', native_name: 'English', direction: 'ltr', is_enabled: true, is_default: true },
  { code: 'ar', native_name: 'العربية', direction: 'rtl', is_enabled: true, is_default: false },
  { code: 'fa', native_name: 'فارسی', direction: 'rtl', is_enabled: true, is_default: false },
] as const;

export const SETTINGS = [
  { key: 'auth.session.idle_timeout_minutes', value: 15 },
  { key: 'auth.session.absolute_lifetime_hours', value: 8 },
  { key: 'auth.session.concurrent_limit', value: 3 },
  { key: 'auth.lockout.failed_attempts', value: 5 },
  { key: 'auth.lockout.base_backoff_seconds', value: 30 },
  { key: 'vault.reveal.auto_hide_seconds', value: 30 },
  { key: 'vault.reveal.rate_limit_per_minute', value: 10 },
  { key: 'audit.retention_days', value: 730 },
  { key: 'i18n.default_locale', value: 'en' },
] as const;

export const AUDIT_LOGS = [
  {
    id: 1,
    occurred_at: '2026-08-29T08:12:00Z',
    action: 'LOGIN_SUCCESS',
    outcome: 'success',
    actor_id: DEMO_USER.id,
    actor_username: DEMO_USER.username,
    actor_ip: '10.10.4.20',
    target_type: 'user',
    target_id: DEMO_USER.id,
    context: {},
  },
  {
    id: 2,
    occurred_at: '2026-08-29T08:14:11Z',
    action: 'CREDENTIAL_VIEWED',
    outcome: 'success',
    actor_id: DEMO_USER.id,
    actor_username: DEMO_USER.username,
    actor_ip: '10.10.4.20',
    target_type: 'credential',
    target_id: 'c1000000-0000-7000-8000-000000000001',
    context: { changed_fields: [] },
  },
] as const;

export const TRANSLATIONS = [
  {
    id: 't1000000-0000-7000-8000-000000000001',
    locale_code: 'en',
    namespace: 'asset',
    translation_key: 'category.network',
    value: 'Network',
  },
] as const;
