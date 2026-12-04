import { useState } from 'react';
import { useSystemRecords } from '../components/system-records-provider';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as navStore } from '@helm/nav';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError, log } from '@helm/core';
import { store as actionsStore, isActive } from '@helm/actions';
import type { ShipAction } from '@helm/actions';
import { useActionTiming } from './use-action-timing';
import { SystemScanCard } from './exploration/system-scan-card';
import { MiningCard } from './exploration/mining-card';
import { SalvageCard } from './exploration/salvage-card';

export function ExplorationActionCard({
	action,
}: {
	action: ShipAction<'survey' | 'mine' | 'salvage'>;
}) {
	const records = useSystemRecords();
	const systemName = useSelect(
		(select) => {
			const node = select(navStore).getNode(action.params.node_id);
			return node && 'title' in node
				? node.title
				: __('Unknown system', 'helm');
		},
		[action.params.node_id]
	);
	const active = isActive(action);
	const { cancelAction } = useDispatch(actionsStore);
	const [stopping, setStopping] = useState(false);
	const [stopError, setStopError] = useState<HelmError | null>(null);
	async function stop() {
		setStopping(true);
		setStopError(null);
		try {
			await cancelAction(action.id);
		} catch (error) {
			const failure = HelmError.safe(
				ErrorCode.ActionsInvalidResponse,
				__(
					'Unable to stop the operation. Retry after the next update.',
					'helm'
				),
				await HelmError.asyncFrom(error)
			);
			log.error('actions.stop_failed', {
				action_id: action.id,
				error: failure,
			});
			setStopError(failure);
		} finally {
			setStopping(false);
		}
	}
	const { remaining } = useActionTiming(
		action.deferred_until,
		active,
		action.result?.cycle_seconds
	);
	const props = {
		systemName,
		remaining,
		onViewDiscoveries: records
			? () =>
					records.openSystem(
						action.params.node_id,
						systemName,
						action.id
					)
			: undefined,
		onStop: () => void stop(),
		stopping,
		stopError,
	};
	if (action.type === 'survey') {
		return (
			<SystemScanCard
				{...props}
				action={action as ShipAction<'survey'>}
			/>
		);
	}
	if (action.type === 'mine') {
		return <MiningCard {...props} action={action as ShipAction<'mine'>} />;
	}
	return <SalvageCard {...props} action={action as ShipAction<'salvage'>} />;
}
