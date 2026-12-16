/**
 * Astrometric Menu — rendered beside a selected astrometric target via Html overlay.
 *
 * Each astrometric action is self-determining: it reads store state via
 * useSelect and returns null when it doesn't apply. The menu composes them
 * inline; CSS (`.helm-context-menu__actions:empty`) hides the wrapper when
 * nothing renders, so the header stays flush on selections with no actions.
 *
 * Dismisses on Escape key.
 */
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ContextMenu, ContextMenuActionItem } from '@helm/ui';
import type { NavigationTarget } from '@helm/astrometric';
import {
	useSystemRecords,
	JumpAstrometricAction,
	ScanRouteAstrometricAction,
	SystemScanAstrometricActions,
	type AstrometricActionProps,
} from '@helm/shell';

export const systemViewLabel = __('System · AU', 'helm');

interface AstrometricMenuProps {
	shipId: number;
	target: NavigationTarget;
	currentNodeId: number;
	selectedDistance: number | null;
	hasActiveAction: boolean;
	onClose: () => void;
}

export function AstrometricMenu({
	shipId,
	target,
	currentNodeId,
	selectedDistance,
	hasActiveAction,
	onClose,
}: AstrometricMenuProps) {
	const records = useSystemRecords();
	// Dismiss on Escape.
	useEffect(() => {
		const handleKeyDown = (event: KeyboardEvent) => {
			if (event.key === 'Escape') {
				onClose();
			}
		};
		document.addEventListener('keydown', handleKeyDown);
		return () => document.removeEventListener('keydown', handleKeyDown);
	}, [onClose]);

	const actionProps: AstrometricActionProps = {
		target,
		currentNodeId,
		selectedDistance,
		hasActiveAction,
		onClose,
	};

	return (
		<ContextMenu
			width={258}
			name={target.label}
			subtitle={
				target.kind === 'star'
					? target.star?.spectral_class ?? undefined
					: undefined
			}
		>
			{target.kind === 'star' && target.nodeId === currentNodeId && (
				<SystemScanAstrometricActions
					shipId={shipId}
					nodeId={target.nodeId}
					busy={hasActiveAction}
					onClose={onClose}
				/>
			)}
			{target.kind === 'star' && records && (
				<ContextMenuActionItem
					label={systemViewLabel}
					detail={
						target.nodeId === currentNodeId
							? __('System records', 'helm')
							: __('Recorded observations', 'helm')
					}
					tone="gold"
					onClick={() => {
						records.openSystem(target.nodeId, target.label);
						onClose();
					}}
				/>
			)}
			<ScanRouteAstrometricAction {...actionProps} />
			<JumpAstrometricAction {...actionProps} />
		</ContextMenu>
	);
}
