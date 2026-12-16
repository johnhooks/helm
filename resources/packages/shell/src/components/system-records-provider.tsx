import {
	createContext,
	useCallback,
	useContext,
	useMemo,
	useState,
} from 'react';
import type { ReactNode } from 'react';
import { sprintf, __ } from '@wordpress/i18n';
import { LcarsModal } from '@helm/ui';

interface SystemRecordsControls {
	systemNodeId: number | null;
	openSystem: (nodeId: number, label: string, actionId?: number) => void;
	closeSystem: () => void;
}

const SystemRecordsContext = createContext<SystemRecordsControls | null>(null);

/**
 * Keeps the modal mounted independently of menus and action cards.
 */
export function SystemRecordsProvider({
	children,
	renderRecords,
	onDraft,
}: {
	children: ReactNode;
	renderRecords?: (
		nodeId: number,
		onDraft: () => void,
		actionId?: number
	) => ReactNode;
	onDraft?: () => void;
}) {
	const [system, setSystem] = useState<{
		nodeId: number;
		label: string;
		actionId?: number;
	} | null>(null);
	const openSystem = useCallback(
		(nodeId: number, label: string, actionId?: number) => {
			setSystem({ nodeId, label, actionId });
		},
		[]
	);
	const closeSystem = useCallback(() => setSystem(null), []);
	const handleDraft = useCallback(() => {
		closeSystem();
		onDraft?.();
	}, [closeSystem, onDraft]);
	const controls = useMemo(
		() =>
			renderRecords
				? {
						openSystem,
						closeSystem,
						systemNodeId: system?.nodeId ?? null,
				  }
				: null,
		[renderRecords, openSystem, closeSystem, system?.nodeId]
	);

	return (
		<SystemRecordsContext.Provider value={controls}>
			{children}
			{system && renderRecords && (
				<LcarsModal
					title={sprintf(
						/* translators: %s: system name. */
						__('%s · System records', 'helm'),
						system.label
					)}
					variant="compact"
					size="medium"
					onRequestClose={closeSystem}
				>
					{renderRecords(system.nodeId, handleDraft, system.actionId)}
				</LcarsModal>
			)}
		</SystemRecordsContext.Provider>
	);
}

export function useSystemRecords() {
	return useContext(SystemRecordsContext);
}
