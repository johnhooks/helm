import { useEffect } from 'react';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as actionsStore } from '@helm/actions';
import type { DraftAction } from '@helm/actions';
import { HelmError, ServerErrorCode } from '@helm/errors';
import { store as navStore } from '@helm/nav';
import { useShip } from '@helm/ships';
import { DraftExplorationView } from './exploration/draft-exploration-view';
import { useSystemScanPreview } from '../hooks/use-system-scan-preview';
import { useSystemExploration } from '../hooks/use-system-exploration';

export function DraftExplorationCard({
	draft,
}: {
	draft: DraftAction<'survey' | 'mine' | 'salvage'>;
}) {
	const { shipId, ship, systems } = useShip();
	const focus =
		'focus' in draft.params ? draft.params.focus ?? 'survey' : 'survey';
	const configuration = `${ship.updated_at}:${ship.power_mode}:${systems
		.map((item) => item.id)
		.join(',')}`;
	const records = useSystemExploration(
		shipId,
		draft.params.node_id,
		configuration,
		draft.type !== 'survey'
	);
	const scanEstimate = useSystemScanPreview(
		shipId,
		draft.type === 'survey'
			? { node_id: draft.params.node_id, focus }
			: null,
		configuration
	);
	const { data } = records;
	const loading =
		draft.type === 'survey' ? scanEstimate.loading : records.loading;
	const error = draft.type === 'survey' ? scanEstimate.error : records.error;
	const refresh =
		draft.type === 'survey' ? scanEstimate.retry : records.refresh;
	const { clearDraft, createAction } = useDispatch(actionsStore);
	const { systemName, submitting, createError } = useSelect(
		(select) => {
			const node = select(navStore).getNode(draft.params.node_id);
			return {
				systemName:
					node && 'title' in node
						? node.title
						: __('Unknown system', 'helm'),
				submitting: select(actionsStore).isCreating(),
				createError: select(actionsStore).getCreateError(),
			};
		},
		[draft.params.node_id]
	);
	const key =
		'discovery_key' in draft.params ? draft.params.discovery_key : null;
	const cause = createError?.cause;
	const invalidTarget =
		cause instanceof HelmError &&
		cause.message === ServerErrorCode.NavigationInvalidTarget
			? cause
			: null;
	const surveyConflict =
		draft.type === 'survey' &&
		focus === 'survey' &&
		cause instanceof HelmError &&
		cause.message === ServerErrorCode.SystemSurveyConflict
			? cause
			: null;
	useEffect(() => {
		// Refresh the draft after a competing action. Only the pilot can confirm it again.
		if (surveyConflict || (draft.type === 'mine' && invalidTarget)) {
			refresh();
		}
	}, [draft.type, invalidTarget, surveyConflict, refresh]);
	return (
		<DraftExplorationView
			draft={draft}
			systemName={systemName}
			scan={scanEstimate.preview}
			operation={
				draft.type !== 'survey'
					? data?.operations[draft.type]
					: undefined
			}
			target={data?.discoveries.find((find) => find.key === key)}
			loading={loading}
			error={error}
			createError={
				surveyConflict && scanEstimate.preview?.survey_complete
					? null
					: surveyConflict ?? invalidTarget ?? createError
			}
			remote={ship.node_id !== draft.params.node_id}
			busy={ship.current_action_id !== null}
			submitting={submitting}
			onCancel={clearDraft}
			onConfirm={() =>
				void createAction(shipId, draft.type, draft.params)
			}
			onRetry={refresh}
		/>
	);
}
