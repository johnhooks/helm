import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ErrorCode, HelmError, ServerErrorCode } from '@helm/errors';
import type { SystemExploration } from '@helm/actions';
import { DraftExplorationCard } from './draft-exploration-card';

const mocks = vi.hoisted(() => ({
	create: vi.fn(),
	cancel: vi.fn(),
	refresh: vi.fn(),
	data: null as SystemExploration | null,
	loading: false,
	error: null as string | null,
	createError: null as HelmError | null,
	ship: {
		node_id: 7,
		current_action_id: null as number | null,
		updated_at: '2026-12-02',
		power_mode: 'normal',
	},
}));
vi.mock('@helm/ships', () => ({
	useShip: () => ({ shipId: 42, ship: mocks.ship, systems: [] }),
}));
vi.mock('../hooks/use-system-exploration', () => ({
	useSystemExploration: () => ({
		data: mocks.data,
		loading: mocks.loading,
		error: mocks.error,
		refresh: mocks.refresh,
	}),
}));
vi.mock('../hooks/use-system-scan-preview', () => ({
	useSystemScanPreview: (
		_ship: number,
		params: { focus?: 'survey' | 'system' } | null
	) => ({
		preview:
			params && mocks.data
				? {
						...mocks.data.scans[params.focus ?? 'survey'],
						initial_power: 100,
						survey_complete: mocks.data.survey_complete,
				  }
				: undefined,
		loading: mocks.loading,
		error: mocks.error,
		retry: mocks.refresh,
	}),
}));
vi.mock('@wordpress/data', async (importOriginal) => ({
	...(await importOriginal<typeof import('@wordpress/data')>()),
	useDispatch: () => ({
		createAction: mocks.create,
		clearDraft: mocks.cancel,
	}),
	useSelect: (selector: (select: () => unknown) => unknown) =>
		selector(() => ({
			getNode: () => ({ title: 'Sol' }),
			isCreating: () => false,
			getCreateError: () => mocks.createError,
		})),
}));
const survey = {
	type: 'survey' as const,
	params: { node_id: 7, focus: 'survey' as const },
};
beforeEach(() => {
	vi.clearAllMocks();
	mocks.loading = false;
	mocks.error = null;
	mocks.createError = null;
	mocks.ship.current_action_id = null;
	mocks.data = {
		node_id: 7,
		current_node_id: 7,
		survey_complete: false,
		systems: [],
		discoveries: [
			{
				key: 'ore',
				kind: 'deposit',
				label: 'Iron pocket',
				details: { remaining_units: 35, last_observed_units: 30 },
			},
		],
		scans: {
			survey: {
				continuous: false,
				cycle_seconds: 300,
				power_per_hour: 17.2,
				work_per_hour: 1.3,
			},
			system: {
				resource_rate: 1.4,
				salvage_rate: 1.5,
				endurance_seconds: 930,
				continuous: true,
				cycle_seconds: 300,
				power_per_hour: 24,
				work_per_hour: 1.4,
			},
		},
		operations: {
			mine: { cycle_seconds: 60, power_cost: 2, max_quantity: 10 },
			salvage: { cycle_seconds: 60, power_cost: 3 },
		},
	};
});
describe('System action drafts', () => {
	it('shows backend estimates and waits for confirmation before creating an action', () => {
		render(<DraftExplorationCard draft={survey} />);
		expect(screen.getByText('17.2')).toBeInTheDocument();
		expect(screen.getByText('Rate')).toBeInTheDocument();
		expect(mocks.create).not.toHaveBeenCalled();
		fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));
		expect(mocks.create).toHaveBeenCalledWith(42, 'survey', survey.params);
	});
	it('cancels a draft without creating an action', () => {
		render(<DraftExplorationCard draft={survey} />);
		fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
		expect(mocks.cancel).toHaveBeenCalledOnce();
		expect(mocks.create).not.toHaveBeenCalled();
	});
	it('uses the selected focus and its backend profile', () => {
		render(
			<DraftExplorationCard
				draft={{
					type: 'survey',
					params: { node_id: 7, focus: 'system' },
				}}
			/>
		);
		expect(screen.getByText('24.0').closest('dl')).toHaveTextContent(
			'MJ/HR'
		);
		expect(screen.getByText('System scan · Sol')).toBeInTheDocument();
		const estimate = screen.getByText('Est. endurance').closest('dl');
		expect(estimate?.querySelector('dt')).toHaveTextContent('MIN');
		expect(estimate?.querySelector('dd')).toHaveTextContent(/^15\.5$/);
		expect(screen.getByText('Prospecting').closest('dl')).toHaveTextContent(
			'1.4'
		);
		expect(
			screen.getByText('Wreck hunting').closest('dl')
		).toHaveTextContent('1.5');
	});
	it('explains sustained scans only when the preview confirms regulation', () => {
		mocks.data!.scans.system.sustained = true;
		render(
			<DraftExplorationCard
				draft={{
					type: 'survey',
					params: { node_id: 7, focus: 'system' },
				}}
			/>
		);
		expect(screen.getByText(/core sustains this scan/)).toBeVisible();
		expect(screen.getByText('No drain')).toBeVisible();
		expect(screen.queryByText(/power runs out/)).not.toBeInTheDocument();
	});
	it('disables submission until estimates load and allows retry after a read error', () => {
		mocks.error = 'Unable to load system records.';
		render(<DraftExplorationCard draft={survey} />);
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
		fireEvent.click(
			screen.getByRole('button', { name: 'Retry estimates' })
		);
		expect(mocks.refresh).toHaveBeenCalledOnce();
	});
	it('prevents repeating a completed system survey from a stale draft', () => {
		mocks.data!.survey_complete = true;
		render(<DraftExplorationCard draft={survey} />);
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
		expect(screen.getByText(/already charted/)).toBeInTheDocument();
	});
	it('refreshes a stale survey once and waits for the pilot to confirm again', () => {
		const view = render(<DraftExplorationCard draft={survey} />);
		mocks.createError = HelmError.safe(
			ErrorCode.ActionsCreateFailed,
			'Unable to dispatch',
			HelmError.from({
				code: ServerErrorCode.SystemSurveyConflict,
				message: 'Survey progress changed.',
				data: { status: 409 },
			})
		);
		mocks.loading = true;
		view.rerender(<DraftExplorationCard draft={survey} />);
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
		mocks.loading = false;
		view.rerender(<DraftExplorationCard draft={survey} />);
		expect(screen.getByText('Survey progress changed.')).toBeVisible();
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeEnabled();
		expect(mocks.refresh).toHaveBeenCalledOnce();
		expect(mocks.create).not.toHaveBeenCalled();
		mocks.data!.survey_complete = true;
		view.rerender(<DraftExplorationCard draft={survey} />);
		expect(screen.getByText(/already charted/)).toBeVisible();
		expect(screen.queryByText('Survey progress changed.')).toBeNull();
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
		expect(mocks.refresh).toHaveBeenCalledOnce();
	});
	it('blocks confirmation after the pilot records an exhausted deposit', () => {
		const draft = {
			type: 'mine' as const,
			params: { node_id: 7, discovery_key: 'ore' },
		};
		const view = render(<DraftExplorationCard draft={draft} />);
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeEnabled();
		mocks.data!.discoveries[0].details.last_observed_units = 0;
		view.rerender(<DraftExplorationCard draft={draft} />);
		expect(screen.getByText(/0 units last observed/i)).toBeVisible();
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
	});
	it('blocks a rejected mining draft without requesting live reserves', () => {
		const draft = {
			type: 'mine' as const,
			params: { node_id: 7, discovery_key: 'ore' },
		};
		const view = render(<DraftExplorationCard draft={draft} />);
		mocks.createError = HelmError.safe(
			ErrorCode.ActionsCreateFailed,
			'Unable to dispatch',
			HelmError.safe(
				ServerErrorCode.NavigationInvalidTarget,
				'This deposit is exhausted.'
			)
		);
		view.rerender(<DraftExplorationCard draft={draft} />);
		expect(screen.getByText('This deposit is exhausted.')).toBeVisible();
		expect(screen.getByText(/30 units last observed/i)).toBeVisible();
		expect(mocks.refresh).not.toHaveBeenCalled();
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
	});
	it('preserves recovery intent and displays the discovered target', () => {
		const draft = {
			type: 'mine' as const,
			params: { node_id: 7, discovery_key: 'ore', quantity: 3 },
		};
		render(<DraftExplorationCard draft={draft} />);
		expect(screen.getByText('Iron pocket')).toBeInTheDocument();
		fireEvent.click(screen.getByRole('button', { name: 'Confirm' }));
		expect(mocks.create).toHaveBeenCalledWith(42, 'mine', draft.params);
	});
	it('keeps a rejected submission visible with its normal error', () => {
		mocks.createError = HelmError.safe(
			ErrorCode.ActionsCreateFailed,
			'Ship is busy'
		);
		render(<DraftExplorationCard draft={survey} />);
		expect(screen.getByText('Ship is busy')).toBeInTheDocument();
	});
});
