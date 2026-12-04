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
		params?: { node_id: number };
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
			details: { remaining_units: 3 },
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
			screen.queryByRole('button', { name: 'Start scanning' })
		).not.toBeInTheDocument();
		expect(mocks.draft).not.toHaveBeenCalled();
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
		render(<SystemDiscoveries nodeId={8} />);
		expect(
			await screen.findByRole('button', { name: 'Mine ≤10 · 2 MJ/cycle' })
		).toBeDisabled();
		expect(screen.getByText(/Recorded knowledge/)).toBeInTheDocument();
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
	it('shows a read error and allows retry without offering an action', async () => {
		mocks.fetch.mockRejectedValueOnce(new Error('Unavailable'));
		render(<SystemDiscoveries nodeId={7} />);
		expect(await screen.findByRole('alert')).toHaveTextContent(
			'Unable to load system records.'
		);
		fireEvent.click(
			screen.getByRole('button', { name: 'Refresh records' })
		);
		expect(await screen.findByText('Iron pocket')).toBeInTheDocument();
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
