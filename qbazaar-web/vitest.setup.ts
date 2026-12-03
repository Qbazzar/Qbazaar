import '@testing-library/jest-dom/vitest';

import ar from '@/i18n/ar.json';
import en from '@/i18n/en.json';
import { registerMessages } from '@/lib/i18n/messages';

// A browser loads only its own language (lib/i18n/client-messages); the tests switch between both.
registerMessages('ar', ar);
registerMessages('en', en);
