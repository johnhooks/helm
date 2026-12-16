import { useSystemRecords } from '../components/system-records-provider';
import { useSelect } from '@wordpress/data';
import { store as navStore } from '@helm/nav';
import { __ } from '@wordpress/i18n';
import { useStopAction } from './use-stop-action';
import { isActive } from '@helm/actions';
import type { ShipAction } from '@helm/actions';
import { useFlightPower } from './flight';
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
	const stop = useStopAction(action.id);
	const { remaining } = useActionTiming(
		action.deferred_until,
		active,
		action.result?.cycle_seconds
	);
	const powerAtCheck = useFlightPower(
		action.ship_post_id,
		active && action.type !== 'survey' ? action.deferred_until : null
	);
	const props = {
		powerAtCheck,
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
		...stop,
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
