import { useDispatch, useSelect } from '@wordpress/data';
import type { DraftAction, ShipAction } from '@helm/actions';
import {
	getScanRoute,
	isScanRoute,
	store as actionsStore,
} from '@helm/actions';
import { store as navStore } from '@helm/nav';
import { useShip, store as shipsStore } from '@helm/ships';
import { useScanPreview } from './use-scan-preview';
import { useStopAction } from '../use-stop-action';
import { useFlightPower } from '../flight';
import type { ShipActionRenderProps } from '../types';
import { DraftScanCard } from './draft-scan-card';
import { ActiveScanCard } from './active-scan-card';
import { CompleteScanCard } from './complete-scan-card';
import { nodeDetails, scanItinerary } from '../itineraries';
import type { NodeDetails } from '../itineraries';
import { getScanTargetName } from './utils';

function DraftScan({ draft }: { draft: DraftAction<'scan_route'> }) {
	const { shipId } = useShip();
	const { targetNode, originNode, isSubmitting, createError, configuration } =
		useSelect(
			(select) => ({
				targetNode: select(navStore).expectNode(
					draft.params.target_node_id
				),
				originNode: select(navStore).getNode(
					draft.params.source_node_id
				),
				isSubmitting: select(actionsStore).isCreating(),
				createError: select(actionsStore).getCreateError(),
				configuration: JSON.stringify([
					select(shipsStore).getShip(shipId),
					select(shipsStore).getSystems(shipId),
				]),
			}),
			[draft.params.target_node_id, draft.params.source_node_id, shipId]
		);
	const forecast = useScanPreview(shipId, draft.params, configuration);
	const targetName = getScanTargetName(targetNode);
	const details: NodeDetails = {
		[draft.params.target_node_id]: nodeDetails(
			targetNode,
			draft.params.target_node_id
		),
		[draft.params.source_node_id]: nodeDetails(
			originNode,
			draft.params.source_node_id
		),
	};
	const { clearDraft, createAction } = useDispatch(actionsStore);
	return (
		<DraftScanCard
			draft={draft}
			targetName={targetName}
			distanceLy={
				originNode
					? Math.hypot(
							targetNode.x - originNode.x,
							targetNode.y - originNode.y,
							targetNode.z - originNode.z
					  )
					: undefined
			}
			itinerary={scanItinerary(draft, targetName, details)}
			onCancel={clearDraft}
			onSubmit={() => createAction(shipId, draft.type, draft.params)}
			isSubmitting={isSubmitting}
			createError={createError}
			preview={forecast.preview}
			previewLoading={forecast.loading}
			previewError={forecast.error}
			onRetryPreview={forecast.retry}
		/>
	);
}

function useScanDetails(action: ShipAction<'scan_route'>) {
	const { targetNode, ...selectedNodes } = useSelect(
		(select) => {
			const nav = select(navStore);
			const ids = new Set([
				action.params.target_node_id,
				...getScanRoute(action).path,
			]);
			const nodes: Record<number, ReturnType<typeof nav.getNode>> = {};
			for (const id of ids) {
				nodes[id] = nav.getNode(id);
			}
			return Object.assign(nodes, {
				targetNode: nav.expectNode(action.params.target_node_id),
			});
		},
		[action]
	);
	const details: NodeDetails = {};
	for (const [id, node] of Object.entries(selectedNodes)) {
		details[Number(id)] = nodeDetails(node, Number(id));
	}
	return { targetName: getScanTargetName(targetNode), details };
}

function ActiveScan({ action }: { action: ShipAction<'scan_route'> }) {
	const stop = useStopAction(action.id);
	const powerAtCheck = useFlightPower(
		action.ship_post_id,
		action.deferred_until
	);
	const { targetName, details } = useScanDetails(action);
	return (
		<ActiveScanCard
			{...stop}
			powerAtCheck={powerAtCheck}
			action={action}
			targetName={targetName}
			itinerary={scanItinerary(action, targetName, details)}
		/>
	);
}

function CompleteScan({ action }: { action: ShipAction<'scan_route'> }) {
	const { targetName, details } = useScanDetails(action);
	return (
		<CompleteScanCard
			action={action}
			targetName={targetName}
			itinerary={scanItinerary(action, targetName, details)}
		/>
	);
}

export function renderScanAction({ action, draft }: ShipActionRenderProps) {
	if (draft && isScanRoute(draft)) {
		return <DraftScan draft={draft} />;
	}
	if (!action || !isScanRoute(action)) {
		return null;
	}
	if (action.status === 'pending' || action.status === 'running') {
		return <ActiveScan action={action} />;
	}
	return <CompleteScan action={action} />;
}
