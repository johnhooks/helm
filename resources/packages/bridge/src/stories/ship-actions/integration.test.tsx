import { expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { RealActionStory } from '../../../../shell/src/ship-actions/story-fixtures/action-store';
import {
	scanAction,
	preview,
	systemRecords,
} from '../../../../shell/src/ship-actions/exploration/action-fixtures';
import { SystemDiscoveries } from '../../components/system-discoveries';
import { Lifecycle } from './story-fixtures';

it('keeps both findings in system records after the pilot stops scanning', async () => {
	const user = userEvent.setup();
	render(<Lifecycle focus="system" />);
	await waitFor(() =>
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeEnabled()
	);
	await user.click(screen.getByRole('button', { name: 'Confirm' }));
	await user.click(
		screen.getByRole('button', { name: 'Receive action update' })
	);
	await user.click(screen.getByRole('button', { name: 'Stop scanning' }));
	expect(await screen.findByText('Stopped')).toBeVisible();
	await user.click(
		screen.getByRole('button', { name: 'View system discoveries' })
	);
	expect(
		await screen.findByText('45 units remaining · 45 observed')
	).toBeVisible();
	expect(screen.getByText('Abandoned survey ship')).toBeVisible();
});

it('loads a system preview, retries failures, and opens accumulated records after store updates', async () => {
	const user = userEvent.setup();
	const running = scanAction();
	const pending = scanAction('survey', {
		status: 'pending',
		result: { ...running.result, survey_discovered: 0, discoveries: [] },
	});
	const finished = scanAction('survey', {
		status: 'fulfilled',
		deferred_until: null,
		result: {
			...running.result,
			survey_discovered: 6,
			survey_complete: true,
			stop_reason: 'survey_complete',
		},
	});
	const fetchPreview = vi
		.fn()
		.mockRejectedValueOnce(new Error('Unavailable'))
		.mockResolvedValue(preview());
	render(
		<RealActionStory
			renderSystemRecords={(nodeId, onDraft, actionId) => (
				<SystemDiscoveries
					nodeId={nodeId}
					actionId={actionId}
					onDraft={onDraft}
				/>
			)}
			scenario={{
				kind: 'survey',
				draft: {
					type: 'survey',
					params: { node_id: 1, focus: 'survey' },
				},
				snapshots: [pending, running, finished],
				records: systemRecords(),
				systemApi: { fetchPreview },
			}}
		/>
	);
	expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
	await screen.findByText('Unable to load scan estimates.');
	await user.click(screen.getByRole('button', { name: 'Retry estimates' }));
	await waitFor(() =>
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeEnabled()
	);
	expect(fetchPreview).toHaveBeenLastCalledWith(
		42,
		{ node_id: 1, focus: 'survey' },
		expect.any(AbortSignal)
	);
	await user.click(screen.getByRole('button', { name: 'Confirm' }));
	await user.click(
		screen.getByRole('button', { name: 'Receive action update' })
	);
	await user.click(
		screen.getByRole('button', { name: 'Receive action update' })
	);
	expect(screen.getByText('New bodies').closest('dl')).toHaveTextContent('2');
	expect(screen.getByText('100.0').closest('dl')).toHaveTextContent(
		'Charted%'
	);
	expect(screen.queryByText('Planet 1')).not.toBeInTheDocument();
	await user.click(
		screen.getByRole('button', { name: 'View system discoveries' })
	);
	expect(
		await screen.findByRole('list', { name: 'Known system bodies' })
	).toHaveTextContent('Planet 5');
	expect(
		screen.getByRole('list', { name: 'Known system bodies' })
	).toHaveTextContent('Asteroid belt 1');
	expect(
		screen.getByRole('button', { name: 'Planet 1 — Found in this scan' })
	).toBeInTheDocument();
	expect(
		screen.getByRole('button', { name: 'Planet 5' })
	).toBeInTheDocument();
});

it('does not award future checkpoint data when the story stops before acquisition', async () => {
	const user = userEvent.setup();
	render(<Lifecycle kind="mine" />);
	await waitFor(() =>
		expect(screen.getByRole('button', { name: 'Confirm' })).toBeEnabled()
	);
	await user.click(screen.getByRole('button', { name: 'Confirm' }));
	await user.click(screen.getByRole('button', { name: 'Stop recovery' }));
	expect(screen.getByText('Ore').closest('dl')).toHaveTextContent('0');
	expect(screen.getByText('2.0 MJ')).toBeVisible();
	expect(screen.queryByRole('progressbar')).not.toBeInTheDocument();
});
