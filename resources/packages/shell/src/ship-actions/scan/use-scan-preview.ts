import { createContext, useContext, useEffect, useState } from 'react';
import { fetchScanPreview } from '@helm/actions';
import type { DraftAction, ScanRoutePreview } from '@helm/actions';

// Story fixtures supply a forecast without submitting requests to a game server.
export const ScanPreviewContext = createContext<ScanRoutePreview | undefined>(
	undefined
);

export function useScanPreview(
	shipId: number,
	params: DraftAction<'scan_route'>['params'],
	configuration: string
) {
	const {
		source_node_id: source,
		target_node_id: target,
		intensity,
	} = params;
	const fixture = useContext(ScanPreviewContext);
	const [retry, setRetry] = useState(0);
	const [state, setState] = useState<{
		key: string;
		preview?: ScanRoutePreview;
		error?: string;
	}>({ key: '' });
	const key = JSON.stringify([
		shipId,
		params.source_node_id,
		params.target_node_id,
		params.intensity,
		configuration,
		retry,
	]);
	useEffect(() => {
		if (fixture) {
			return;
		}
		const controller = new AbortController();
		fetchScanPreview(
			shipId,
			{ source_node_id: source, target_node_id: target, intensity },
			controller.signal
		)
			.then((preview) => {
				if (!controller.signal.aborted) {
					setState({ key, preview });
				}
			})
			.catch((error: { message?: string }) => {
				if (!controller.signal.aborted) {
					setState({
						key,
						error:
							error.message ??
							'Could not load the scan forecast.',
					});
				}
			});
		return () => controller.abort();
	}, [key, fixture, shipId, source, target, intensity]);
	const current = state.key === key ? state : undefined;
	return {
		preview: fixture ?? current?.preview,
		loading: !fixture && !current,
		error: fixture ? undefined : current?.error,
		retry: () => setRetry((value) => value + 1),
	};
}
