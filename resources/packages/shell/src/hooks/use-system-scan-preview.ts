import { useCallback, useContext, useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError, log } from '@helm/core';
import { SystemExplorationApiContext } from './system-exploration-api';
import type { DraftAction, SystemScanPreview } from '@helm/actions';

export function useSystemScanPreview(
	shipId: number,
	params: DraftAction<'survey'>['params'] | null,
	configuration: string
) {
	const { fetchPreview } = useContext(SystemExplorationApiContext);
	const [revision, setRevision] = useState(0);
	const retry = useCallback(() => setRevision((value) => value + 1), []);
	const [state, setState] = useState<{
		key: string;
		preview?: SystemScanPreview;
		error?: HelmError;
	}>({ key: '' });
	const node = params?.node_id;
	const focus = params?.focus ?? 'survey';
	const key = JSON.stringify([shipId, node, focus, configuration, revision]);
	useEffect(() => {
		if (node === undefined) {
			return;
		}
		const controller = new AbortController();
		fetchPreview(shipId, { node_id: node, focus }, controller.signal)
			.then((preview) => {
				if (!controller.signal.aborted) {
					setState({ key, preview });
				}
			})
			.catch(async (error: unknown) => {
				if (controller.signal.aborted) {
					return;
				}
				const failure = HelmError.safe(
					ErrorCode.ActionsInvalidResponse,
					__('Unable to load scan estimates.', 'helm'),
					await HelmError.asyncFrom(error)
				);
				if (!controller.signal.aborted) {
					log.error('actions.system_preview_failed', {
						ship_id: shipId,
						node_id: node,
						focus,
						error: failure,
					});
					setState({ key, error: failure });
				}
			});
		return () => controller.abort();
	}, [shipId, node, focus, key, fetchPreview]);
	const current = state.key === key ? state : undefined;
	return {
		preview: current?.preview,
		loading: params !== null && !current,
		error: current?.error?.detail,
		failure: current?.error,
		retry,
	};
}
