import type { ReactElement } from 'react';

import { FeaturesProvider } from './FeaturesProvider';

/** A tree rendered with the payments switch on or off, as the root layout sets it from the API. */
export function withPayments(ui: ReactElement, payments = true): ReactElement {
  return <FeaturesProvider payments={payments}>{ui}</FeaturesProvider>;
}
