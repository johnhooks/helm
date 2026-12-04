import { useContext, useEffect, useState } from 'react';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError, log } from '@helm/core';
import { store as actionsStore } from '@helm/actions';
import { SystemExplorationApiContext } from './system-exploration-api';
import { acquireSystemRecords } from './system-record-requests';
import type { SystemExploration } from '@helm/actions';

/**
 * Read private records and server quotes; discard replies for an old ship or system.
 */
export function useSystemExploration(
	shipId: number,
	nodeId: number,
	configuration = '',
	enabled = true
) {
	const { fetchRecords } = useContext(SystemExplorationApiContext);
	// Empty scan checkpoints and unrelated actions do not change system observations.
	const knowledgeRevision = useSelect(
		(select) =>
			JSON.stringify(
				select(actionsStore)
					.getActions(shipId)
					.filter(
						(action) =>
							['survey', 'mine', 'salvage'].includes(
								action.type
							) &&
							'node_id' in action.params &&
							action.params.node_id === nodeId
					)
					.map((action) => {
						const result = action.result;
						return [
							action.id,
							action.status === 'pending' ||
							action.status === 'running'
								? 'active'
								: action.status,
							result && 'discoveries' in result
								? result.discoveries
								: undefined,
							result && 'quantity' in result
								? result.quantity
								: undefined,
							result && 'items' in result
								? result.items
								: undefined,
						];
					})
			),
		[shipId, nodeId]
	);
	const [snapshot, setSnapshot] = useState<{
		shipId: number;
		data: SystemExploration;
	} | null>(null);
	const [loading, setLoading] = useState(true);
	const [error, setError] = useState<HelmError | null>(null);
	const [revision, setRevision] = useState(0);
	useEffect(() => {
		if (!enabled) {
			return;
		}
		let current = true;
		const request = acquireSystemRecords(
			fetchRecords,
			shipId,
			nodeId,
			JSON.stringify([knowledgeRevision, configuration, revision])
		);
		setLoading(true);
		setError(null);
		void (async () => {
			try {
				const data = await request.promise;
				if (current) {
					setSnapshot({ shipId, data });
				}
			} catch (caught) {
				if (!current) {
					return;
				}
				const failure = HelmError.safe(
					ErrorCode.ActionsInvalidResponse,
					__('Unable to load system records.', 'helm'),
					await HelmError.asyncFrom(caught)
				);
				if (current) {
					log.error('actions.system_records_failed', {
						ship_id: shipId,
						node_id: nodeId,
						error: failure,
					});
					setError(failure);
				}
			} finally {
				if (current) {
					setLoading(false);
				}
			}
		})();
		return () => {
			current = false;
			request.release();
		};
	}, [
		shipId,
		nodeId,
		knowledgeRevision,
		configuration,
		revision,
		enabled,
		fetchRecords,
	]);
	return {
		data:
			snapshot?.shipId === shipId && snapshot.data.node_id === nodeId
				? snapshot.data
				: null,
		loading,
		error: error?.detail ?? null,
		failure: error,
		refresh: () => setRevision((value) => value + 1),
	};
}
