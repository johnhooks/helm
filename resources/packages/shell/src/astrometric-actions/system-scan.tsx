import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as actionsStore } from '@helm/actions';
import type { SystemScanFocus } from '@helm/actions';
import { ContextMenuActionItem } from '@helm/ui';
import { useSystemExploration } from '../hooks/use-system-exploration';

/**
 * Mounted only for the ship's current system. Completion comes from private server records.
 */
export function SystemScanAstrometricActions({
	shipId,
	nodeId,
	busy,
	onClose,
}: {
	shipId: number;
	nodeId: number;
	busy: boolean;
	onClose: () => void;
}) {
	const { data, loading, error, refresh } = useSystemExploration(
		shipId,
		nodeId
	);
	const { draftCreate } = useDispatch(actionsStore);
	const draft = (focus: SystemScanFocus) => {
		draftCreate({ type: 'survey', params: { node_id: nodeId, focus } });
		onClose();
	};
	if (error) {
		return (
			<ContextMenuActionItem
				label={__('Retry scan options', 'helm')}
				detail={error}
				onClick={refresh}
			/>
		);
	}
	if (!data?.survey_complete) {
		return (
			<ContextMenuActionItem
				label={__('System Scan', 'helm')}
				detail={
					loading
						? __('Loading scan options…', 'helm')
						: __('Chart planets and belts', 'helm')
				}
				disabled={busy || loading || !data}
				onClick={() => draft('survey')}
			/>
		);
	}
	return (
		<>
			<ContextMenuActionItem
				label={__('Scan Resources', 'helm')}
				detail={__('Search for deposits', 'helm')}
				disabled={busy || loading}
				onClick={() => draft('resources')}
			/>
			<ContextMenuActionItem
				label={__('Scan Salvage', 'helm')}
				detail={__('Search for wrecks', 'helm')}
				disabled={busy || loading}
				onClick={() => draft('salvage')}
			/>
		</>
	);
}
