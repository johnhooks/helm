import { createContext } from 'react';
import { fetchSystemExploration, fetchSystemScanPreview } from '@helm/actions';

/**
 * Transport boundary shared by live hooks and isolated action stories.
 */
export const SystemExplorationApiContext = createContext({
	fetchRecords: fetchSystemExploration,
	fetchPreview: fetchSystemScanPreview,
});
