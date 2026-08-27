import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach, vi } from 'vitest';
import { initialiseI18n } from '@/shared/i18n';

initialiseI18n();

// The clipboard stub is installed per-test by `userEvent.setup()`, which also lets assertions
// read back what was copied. Stubbing it here as well would clash with that.

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});
