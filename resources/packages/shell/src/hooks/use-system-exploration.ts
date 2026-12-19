import { useCallback, useContext, useEffect, useState } from 'react';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError, log } from '@helm/core';
import { store as actionsStore } from '@helm/actions';
import { SystemExplorationApiContext } from './system-exploration-api';
import { acquireSystemRecords } from './system-record-requests';
import type { SystemExploration } from '@helm/actions';

// Keep historical observations usable while a failed reserve read is retried.
function withoutReserves(data: SystemExploration): SystemExploration {
	return {
		...data,
		discoveries: data.discoveries.map((find) => {
			if (find.kind !== 'deposit') {
				return find;
			}
			const details = { ...find.details };
			delete details.current_units;
			return { ...find, details };
		}),
	};
}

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
	const refresh = useCallback(() => setRevision((value) => value + 1), []);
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
					setSnapshot((previous) =>
						previous?.shipId === shipId &&
						previous.data.node_id === nodeId
							? { shipId, data: withoutReserves(previous.data) }
							: previous
					);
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
	const data =
		snapshot?.shipId === shipId && snapshot.data.node_id === nodeId
			? snapshot.data
			: null;
	// Other pilots can extract ore without sending an event to this ship.
	const hasDeposits =
		enabled &&
		data?.discoveries?.some(
			(find) =>
				find.kind === 'deposit' && find.details.current_units !== 0
		);
	useEffect(() => {
		if (!hasDeposits || loading) {
			return;
		}
		function refreshVisible() {
			if (!document.hidden) {
				refresh();
			}
		}
		const timer = window.setInterval(refreshVisible, 60_000);
		document.addEventListener('visibilitychange', refreshVisible);
		return () => {
			window.clearInterval(timer);
			document.removeEventListener('visibilitychange', refreshVisible);
		};
	}, [hasDeposits, loading, refresh]);

	return {
		data,
		loading,
		error: error?.detail ?? null,
		failure: error,
		refresh,
	};
}
