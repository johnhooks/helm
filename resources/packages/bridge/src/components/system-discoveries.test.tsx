import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { SystemDiscoveries } from './system-discoveries';

const mocks = vi.hoisted(() => ({
	fetch: vi.fn(),
	draft: vi.fn(),
	latest: null as null | {
		id: number;
		status: string;
		updated_at: string;
		type?: string;
		params?: { node_id: number; discovery_key?: string };
	},
	ship: { node_id: 7, current_action_id: null as number | null },
}));
vi.mock('@wordpress/api-fetch', () => ({ default: mocks.fetch }));
vi.mock('@helm/ships', () => ({
	useShip: () => ({ shipId: 42, ship: mocks.ship }),
}));
vi.mock('@wordpress/data', async (importOriginal) => ({
	...(await importOriginal<typeof import('@wordpress/data')>()),
	useDispatch: () => ({ draftCreate: mocks.draft }),
	useSelect: (selector: (select: () => unknown) => unknown) =>
		selector(() => ({
			getActions: () => (mocks.latest ? [mocks.latest] : []),
			isCreating: () => false,
			getDraft: () => null,
			getNode: () => ({ title: 'Sol', spectral_class: 'G' }),
		})),
}));
const snapshot = {
	node_id: 7,
	current_node_id: 7,
	survey_complete: true,
	operations: {
		mine: { cycle_seconds: 60, power_cost: 2, max_quantity: 10 },
		salvage: { cycle_seconds: 60, power_cost: 3 },
	},
	scans: {},
	systems: [],
	cargo: [],
	discoveries: [
		{
			key: 'deposit',
			kind: 'deposit',
			label: 'Iron pocket',
			details: { remaining_units: 10, current_units: 3 },
		},
	],
};
describe('System records', () => {
	beforeEach(() => {
		vi.clearAllMocks();
		mocks.latest = null;
		mocks.ship.current_action_id = null;
		mocks.fetch.mockResolvedValue(snapshot);
	});
	it('shows recorded discoveries without scan-launch controls', async () => {
		render(<SystemDiscoveries nodeId={7} />);
		expect(await screen.findByText('Iron pocket')).toBeInTheDocument();
		expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
		expect(
			screen.queryByRole('button', { name: /refresh|retry/i })
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole('button', { name: 'Start scanning' })
		).not.toBeInTheDocument();
		expect(mocks.draft).not.toHaveBeenCalled();
	});
	it('updates known reserves when returning to the tab and keeps the first observation', async () => {
		render(<SystemDiscoveries nodeId={7} />);
		expect(
			await screen.findByText('3 units remaining · 10 observed')
		).toBeVisible();
		mocks.fetch.mockResolvedValue({
			...snapshot,
			discoveries: [
				{
					...snapshot.discoveries[0],
					details: { remaining_units: 10, current_units: 0 },
				},
			],
		});
		fireEvent(document, new Event('visibilitychange'));
		expect(
			await screen.findByText('0 units remaining · 10 observed')
		).toBeVisible();
		expect(screen.getByRole('button', { name: /Mine/ })).toBeDisabled();
	});
	it('keeps the first observation but hides stale reserves until a refresh succeeds', async () => {
		render(<SystemDiscoveries nodeId={7} />);
		expect(
			await screen.findByText('3 units remaining · 10 observed')
		).toBeVisible();

		mocks.fetch.mockRejectedValueOnce({
			code: 'helm.system.exploration_read_failed',
			message: 'Unable to load system records.',
			data: { status: 500 },
		});
		fireEvent(document, new Event('visibilitychange'));
		expect(await screen.findByRole('alert')).toBeVisible();
		expect(
			screen.getByText('Reserves unavailable · 10 observed')
		).toBeVisible();
		expect(screen.getByRole('button', { name: /Mine/ })).toBeDisabled();

		fireEvent(document, new Event('visibilitychange'));
		expect(
			await screen.findByText('3 units remaining · 10 observed')
		).toBeVisible();
		expect(screen.getByRole('button', { name: /Mine/ })).toBeEnabled();
		expect(screen.queryByRole('alert')).not.toBeInTheDocument();
	});
	it('distinguishes a missing reserve from an empty one', async () => {
		mocks.fetch.mockResolvedValue({
			...snapshot,
			discoveries: [
				{
					...snapshot.discoveries[0],
					details: { remaining_units: 10 },
				},
			],
		});
		render(<SystemDiscoveries nodeId={7} />);
		expect(
			await screen.findByText('Reserves unavailable · 10 observed')
		).toBeVisible();
		expect(screen.getByRole('button', { name: /Mine/ })).toBeDisabled();
	});
	it('offers a scan draft in the local map dialog and closes after selection', async () => {
		mocks.fetch.mockResolvedValue({ ...snapshot, survey_complete: false });
		const close = vi.fn();
		render(<SystemDiscoveries nodeId={7} allowScans onDraft={close} />);
		fireEvent.click(
			await screen.findByRole('button', { name: 'System scan' })
		);
		expect(mocks.draft).toHaveBeenCalledWith({
			type: 'survey',
			params: { node_id: 7, focus: 'system' },
		});
		expect(close).toHaveBeenCalledOnce();
	});
	it('drafts recovery and closes the system view without starting an action', async () => {
		const close = vi.fn();
		render(<SystemDiscoveries nodeId={7} onDraft={close} />);
		fireEvent.click(
			await screen.findByRole('button', { name: 'Mine ≤10 · 2 MJ/cycle' })
		);
		expect(mocks.draft).toHaveBeenCalledWith({
			type: 'mine',
			params: { node_id: 7, discovery_key: 'deposit' },
		});
		expect(close).toHaveBeenCalledOnce();
	});
	it('keeps remote records read only', async () => {
		mocks.fetch.mockResolvedValue({ ...snapshot, node_id: 8 });
		render(<SystemDiscoveries nodeId={8} allowScans />);
		expect(
			await screen.findByRole('button', { name: 'Mine ≤10 · 2 MJ/cycle' })
		).toBeDisabled();
		expect(screen.getByText(/Recorded knowledge/)).toBeInTheDocument();
		expect(
			screen.queryByRole('button', {
				name: /system scan|system survey/i,
			})
		).toBeNull();
	});
	it('prevents recovery while the ship is busy', async () => {
		mocks.ship.current_action_id = 22;
		render(<SystemDiscoveries nodeId={7} />);
		expect(
			await screen.findByRole('button', { name: 'Mine ≤10 · 2 MJ/cycle' })
		).toBeDisabled();
	});
	it('refreshes records after an action update', async () => {
		const view = render(<SystemDiscoveries nodeId={7} />);
		await screen.findByText('Iron pocket');
		mocks.latest = {
			id: 4,
			type: 'survey',
			params: { node_id: 7 },
			status: 'running',
			updated_at: '2026-12-02T01:00:00Z',
		};
		view.rerender(<SystemDiscoveries nodeId={7} />);
		await waitFor(() => expect(mocks.fetch).toHaveBeenCalledTimes(2));
	});
	it('shows a read error without offering manual controls', async () => {
		mocks.fetch.mockRejectedValueOnce(new Error('Unavailable'));
		render(<SystemDiscoveries nodeId={7} allowScans />);
		expect(await screen.findByRole('alert')).toHaveTextContent(
			'Unable to load system records.'
		);
		expect(screen.queryByRole('button')).not.toBeInTheDocument();
	});
});

it('shows only recorded planet glyphs in a compact system overview and excludes cargo', async () => {
	mocks.fetch.mockResolvedValue({
		...snapshot,
		discoveries: [
			...snapshot.discoveries,
			{
				key: 'known:1',
				kind: 'planet',
				label: 'Planet 1',
				details: { type: 'gas-giant', orbit_au: 5.2 },
			},
		],
	});
	const { container } = render(<SystemDiscoveries nodeId={7} />);
	await screen.findByText('Iron pocket');
	expect(container.querySelector('.helm-discovery-map')).toBeInTheDocument();
	expect(container.querySelectorAll('.helm-planet-glyph')).toHaveLength(1);
	expect(
		container.querySelector('.helm-planet-glyph--gasGiant')
	).toBeInTheDocument();
	expect(
		screen.queryByRole('button', { name: /Cargo/i })
	).not.toBeInTheDocument();
});

it('identifies the recovery target and shares its instrument with the system glyph', async () => {
	mocks.latest = {
		id: 5,
		status: 'running',
		type: 'mine',
		params: { node_id: 7, discovery_key: 'deposit' },
		updated_at: '2026-12-02T01:00:00Z',
	};
	const view = render(
		<SystemDiscoveries
			nodeId={7}
			actionId={5}
			allowScans
			instrument="mine"
		/>
	);
	const deposit = await screen.findByText('Iron pocket');
	expect(deposit.closest('li')).toHaveTextContent('Mining');
	expect(view.container.querySelector('.helm-action-ring')).toHaveAttribute(
		'data-action',
		'mine'
	);
	expect(screen.queryByRole('button', { name: /Mine ≤/ })).toBeNull();
	view.rerender(<SystemDiscoveries nodeId={7} actionId={5} allowScans />);
	expect(view.container.querySelector('.helm-action-ring')).toBeNull();
});
