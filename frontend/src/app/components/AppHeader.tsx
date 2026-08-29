import { Languages, Moon, ShieldCheck, Sun, UserCog } from 'lucide-react';
import { NavLink } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useTheme } from '@/app/providers/ThemeProvider';
import { APP_PATHS } from '@/features/docs/constants';
import { Badge } from '@/shared/components/ui/Badge';
import { Button } from '@/shared/components/ui/Button';
import { SUPPORTED_LOCALES } from '@/shared/i18n';
import { useSessionStore } from '@/shared/auth/session.store';
import { PERMISSION_SETS_BY_ROLE } from '@/demo/demoSession';
import { Can } from '@/shared/rbac/Can';
import { PERMISSIONS, ROLES, type Role } from '@/shared/rbac/permissions';
import { cn } from '@/shared/lib/cn';

/**
 * Application chrome: identity, locale, theme.
 *
 * The role selector is a demonstration affordance for this preview build, standing in for a real
 * sign-in. It is confined to `@/demo` so production code never depends on it.
 */
export function AppHeader() {
  const { t, i18n } = useTranslation('common');
  const { theme, toggleTheme } = useTheme();
  const user = useSessionStore((state) => state.user);
  const signIn = useSessionStore((state) => state.signIn);

  const changeRole = (role: Role): void => {
    if (user === null) {
      return;
    }

    signIn({ ...user, role }, PERMISSION_SETS_BY_ROLE[role]);
  };

  return (
    <header className="flex h-14 shrink-0 items-center justify-between gap-4 border-b border-[var(--color-border)] bg-[var(--color-surface)] px-4">
      <div className="flex items-center gap-2.5">
        <ShieldCheck className="size-5 text-[var(--color-accent)]" aria-hidden="true" />
        <div className="leading-tight">
          <p className="text-sm font-semibold text-[var(--color-text)]">{t('app.name')}</p>
          <p className="text-[11px] text-[var(--color-text-subtle)]">{t('app.tagline')}</p>
        </div>
        <nav aria-label={t('nav.label')} className="ms-4 flex items-center gap-1">
          <HeaderNavLink to={APP_PATHS.vault} end>
            {t('nav.vault')}
          </HeaderNavLink>
          <Can permission={PERMISSIONS.manageSystemSettings}>
            <HeaderNavLink to={APP_PATHS.docs}>{t('nav.docs')}</HeaderNavLink>
          </Can>
        </nav>
      </div>

      <div className="flex items-center gap-2">
        <label className="flex items-center gap-1.5">
          <UserCog className="size-4 text-[var(--color-text-subtle)]" aria-hidden="true" />
          <span className="sr-only">{t('role.administrator')}</span>
          <select
            value={user?.role ?? ROLES.administrator}
            onChange={(event) => {
              changeRole(event.target.value as Role);
            }}
            className="h-8 rounded-[var(--radius-control)] border border-[var(--color-border)] bg-[var(--color-surface)] px-2 text-xs text-[var(--color-text)]"
          >
            {Object.values(ROLES).map((role) => (
              <option key={role} value={role}>
                {t(`role.${role}`)}
              </option>
            ))}
          </select>
        </label>

        <label className="flex items-center gap-1.5">
          <Languages className="size-4 text-[var(--color-text-subtle)]" aria-hidden="true" />
          <span className="sr-only">{t('language.select')}</span>
          <select
            value={i18n.language}
            onChange={(event) => void i18n.changeLanguage(event.target.value)}
            className="h-8 rounded-[var(--radius-control)] border border-[var(--color-border)] bg-[var(--color-surface)] px-2 text-xs text-[var(--color-text)]"
          >
            {SUPPORTED_LOCALES.map((locale) => (
              <option key={locale.code} value={locale.code}>
                {locale.nativeName}
              </option>
            ))}
          </select>
        </label>

        <Button size="sm" variant="ghost" onClick={toggleTheme} aria-label={t('theme.toggle')}>
          {theme === 'dark' ? (
            <Sun className="size-4" aria-hidden="true" />
          ) : (
            <Moon className="size-4" aria-hidden="true" />
          )}
        </Button>

        <Badge tone="accent">{t(`role.${user?.role ?? ROLES.administrator}`)}</Badge>
      </div>
    </header>
  );
}

function HeaderNavLink({
  to,
  end = false,
  children,
}: {
  readonly to: string;
  readonly end?: boolean;
  readonly children: string;
}) {
  return (
    <NavLink
      to={to}
      end={end}
      className={({ isActive }) =>
        cn(
          'rounded-[var(--radius-control)] px-2.5 py-1 text-xs font-medium',
          isActive
            ? 'bg-[var(--color-surface-sunken)] text-[var(--color-text)]'
            : 'text-[var(--color-text-muted)] hover:text-[var(--color-text)]',
        )
      }
    >
      {children}
    </NavLink>
  );
}
