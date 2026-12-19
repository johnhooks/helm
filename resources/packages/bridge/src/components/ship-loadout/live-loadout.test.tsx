import { dispatch, select } from '@wordpress/data';
import { store } from '@helm/ships';
import { ErrorCode, HelmError, ServerErrorCode } from '@helm/errors';
import {
	act,
	fireEvent,
	render,
	screen,
	waitFor,
} from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import type { Product } from '@helm/types';
import type { FittedItem, LoadoutSnapshot, ShipCargoItem } from '@helm/ships';
import { catalog, presets } from '../../stories/ship-loadout/loadout';
import { ShipCargo } from '../ship-cargo';
import { LiveLoadout } from './live-loadout';
import { readouts } from './performance';

vi.mock('@wordpress/api-fetch');
vi.mock('@helm/ships', async (original) => ({
	...(await original<typeof import('@helm/ships')>()),
	useShip: () => ({ ship: bridge.ship, shipId: 17, systems: bridge.fitted }),
}));
let bridge: LoadoutSnapshot;
const api = vi.mocked(apiFetch);
const stamp = '2026-01-10T12:00:00Z';

function item(model: Partial<Product>, id: number): FittedItem {
	return {
		id,
		product_id: id + 100,
		slot: model.type!,
		product: { id: id + 100, ...model } as Product,
		life: model.hp ?? null,
		condition: 1,
		usage_count: 0,
		created_at: stamp,
		updated_at: stamp,
	};
}

function fixture(): LoadoutSnapshot {
	const boost = item(
		catalog.drive.find((model) => model.slug === 'dr_705')!,
		8
	);
	return {
		ship: {
			id: 17,
			power_mode: 'normal',
			current_action_id: null,
			node_id: 1,
			power_max: 100,
			power_full_at: null,
			shields_max: 100,
			shields_full_at: null,
			hull_integrity: 100,
			hull_max: 100,
			created_at: stamp,
			updated_at: stamp,
		},
		volume: 300,
		cargo_used: 45,
		revision: 'a'.repeat(64),
		fitted: Object.values(presets.Utility).map((model, i) =>
			item(model, i + 1)
		),
		spares: [{ ...boost, slot: null }],
	};
}

beforeEach(() => {
	bridge = fixture();
	api.mockReset();
	dispatch(store).invalidateInventory();
	dispatch(store).receiveShip(bridge.ship);
});
afterEach(() => vi.restoreAllMocks());

function button(name: string | RegExp) {
	return screen.getByRole('button', { name });
}

function swappedDrive(): LoadoutSnapshot {
	const old = bridge.fitted.find((row) => row.slot === 'drive')!;
	return {
		...bridge,
		revision: 'b'.repeat(64),
		cargo_used: 30,
		fitted: bridge.fitted.map((row) =>
			row === old ? { ...bridge.spares[0], slot: 'drive' } : row
		),
		spares: [{ ...old, slot: null }],
	};
}

function cargoFor(snapshot: LoadoutSnapshot): ShipCargoItem[] {
	return snapshot.spares.map(({ id, product, life }) => ({
		inventory_id: id,
		label: product.label,
		quantity: 1,
		life,
	}));
}

async function preview() {
	render(<LiveLoadout />);
	fireEvent.click(await screen.findByRole('button', { name: /^Drive,/ }));
	fireEvent.click(screen.getByRole('radio', { name: /DR-705/ }));
}

it('shows the sustained search capability when previewing an Endurance core', async () => {
	const spare = item(presets.Survey.core, 9);
	bridge.spares = [{ ...spare, slot: null }];
	api.mockResolvedValueOnce(bridge);
	render(<LiveLoadout />);
	fireEvent.click(await screen.findByRole('button', { name: /^Warp core,/ }));
	expect(screen.queryByText(/without draining/)).not.toBeInTheDocument();
	fireEvent.click(screen.getByRole('radio', { name: /Epoch-E/ }));
	expect(screen.getByText(/without draining/)).toBeVisible();
});

it('previews real hold contents and only updates the bridge after both items are confirmed', async () => {
	api.mockResolvedValueOnce(cargoFor(bridge));
	await dispatch(store).loadCargo(17);
	api.mockResolvedValueOnce(bridge);
	await preview();
	expect(select(store).getCargo()?.items).toEqual(cargoFor(bridge));
	expect(screen.getByText(/^Cargo /)).toHaveTextContent(
		'Cargo 30 / 185 m³ · 155 m³ free'
	);
	const next = swappedDrive();
	api.mockResolvedValueOnce(next);
	fireEvent.click(button('Swap drive'));
	expect(button('Swapping…')).toBeDisabled();
	await waitFor(() =>
		expect(select(store).getLoadout()?.snapshot).toEqual(next)
	);
	expect(select(store).getCargo()).toBeNull();
	expect(api).toHaveBeenLastCalledWith({
		method: 'POST',
		signal: expect.any(AbortSignal),
		path: '/helm/v1/ships/17/loadout',
		data: { slot: 'drive', inventory_id: 8, revision: 'a'.repeat(64) },
	});
	expect(button(/^Drive, DR-705/)).toHaveFocus();
	expect(screen.queryByText('Discard')).toBeNull();
});

it('keeps a compatible preview during ship updates and only swaps against fresh inventory', async () => {
	api.mockResolvedValueOnce(bridge);
	await preview();
	const control = button(/^Drive,.*previewing/);
	const ship = { ...bridge.ship, power_mode: 'overdrive' };
	let finish!: (data: LoadoutSnapshot) => void;
	api.mockReturnValueOnce(
		new Promise<LoadoutSnapshot>((resolve) => {
			finish = resolve;
		})
	);
	act(() => {
		dispatch(store).receiveShipState(ship);
	});
	await screen.findByText(/Loading ship systems/);
	expect(button('Swap drive')).toBeDisabled();
	expect(button(/^Drive,.*previewing/)).toBe(control);
	const revision = 'd'.repeat(64);
	finish({ ...bridge, ship, revision });
	await screen.findByText(/overdrive power/);
	expect(button(/^Drive,.*previewing/)).toBe(control);
	expect(button('Swap drive')).toBeEnabled();
	expect(screen.getByText('Recharge').closest('dl')).toHaveTextContent(
		'13 MJ'
	);
	api.mockResolvedValueOnce({ ...swappedDrive(), ship });
	fireEvent.click(button('Swap drive'));
	await screen.findByText('Fitted performance');
	expect(api).toHaveBeenLastCalledWith(
		expect.objectContaining({
			data: { slot: 'drive', inventory_id: 8, revision },
		})
	);
});

it('drops a removed spare and does not reselect it when it returns', async () => {
	api.mockResolvedValueOnce(bridge);
	await preview();
	api.mockResolvedValueOnce({ ...bridge, spares: [] });
	act(() => {
		dispatch(store).invalidateInventory();
	});
	await screen.findByText(/0 spares aboard/);
	expect(screen.queryByText('Discard')).toBeNull();
	expect(screen.queryByRole('button', { name: 'Refresh' })).toBeNull();
	api.mockResolvedValueOnce(bridge);
	act(() => {
		dispatch(store).invalidateInventory();
	});
	await screen.findByText(/1 spare aboard/);
	expect(button('Swap drive')).toBeDisabled();
	expect(screen.getByRole('radio', { name: /DR-705/ })).not.toBeChecked();
});

it('waits for a pending exchange before reconciling a refit broadcast', async () => {
	const ships = dispatch(store);
	const next = swappedDrive();
	await ships.receiveLoadout(bridge);
	let finish!: (snapshot: LoadoutSnapshot) => void;
	api.mockReturnValueOnce(
		new Promise<LoadoutSnapshot>((resolve) => {
			finish = resolve;
		})
	);
	const spare = bridge.spares[0];
	const saving = ships.refit(bridge, 'drive', spare.id);
	ships.invalidateInventory();
	expect(select(store).getLoadout()).toMatchObject({
		saving: true,
		stale: true,
	});
	finish(next);
	expect(await saving).toBe(false);
	expect(select(store).getLoadout()).toBeNull();
	expect(select(store).getCargo()).toBeNull();
});

it('keeps comparisons available while the ship is busy', async () => {
	bridge.ship.current_action_id = 81;
	api.mockResolvedValueOnce(bridge);
	await preview();
	expect(screen.getByText('Preview performance')).toBeVisible();
	expect(screen.getByText(/Ship busy/)).toBeVisible();
	expect(button('Swap drive')).toBeDisabled();
	expect(api).toHaveBeenCalledTimes(1);
});

it('shows an Origin conflict and preserves its code and status', async () => {
	api.mockResolvedValueOnce(bridge);
	await preview();
	const message = 'Ship or inventory changed. Refresh before swapping.';
	api.mockRejectedValueOnce(
		new Response(
			JSON.stringify({
				code: 'helm.loadout.conflict',
				message,
				data: { status: 409 },
			}),
			{ status: 409 }
		)
	);
	fireEvent.click(button('Swap drive'));
	expect(await screen.findByRole('alert')).toHaveTextContent(message);
	const error = select(store).getLoadout()?.error;
	expect(error).toBeInstanceOf(HelmError);
	expect(error?.message).toBe(ServerErrorCode.LoadoutConflict);
	expect(error?.status).toBe(409);
	expect(button('Swap drive')).toBeDisabled();
});

it('keeps technical load failures in the error chain and off screen', async () => {
	const failure = new Error('Internal transport detail');
	api.mockRejectedValueOnce(failure);
	render(<LiveLoadout />);
	expect(await screen.findByRole('alert')).toHaveTextContent(
		/Unable to load all ship systems/
	);
	expect(screen.queryByText(/Internal transport detail/)).toBeNull();
	const error = select(store).getLoadout()?.error;
	expect(error?.message).toBe(ErrorCode.ShipsLoadoutFailed);
	expect(error?.cause).toBeInstanceOf(HelmError);
	expect(error?.cause).toMatchObject({ cause: failure, isSafe: false });
});

it('rejects an unconfirmed response and clears the stale preview on refresh', async () => {
	api.mockResolvedValue(bridge);
	await preview();
	fireEvent.click(button('Swap drive'));
	expect(await screen.findByRole('alert')).toHaveTextContent(/unconfirmed/);
	expect(button('Swap drive')).toBeDisabled();
	expect(select(store).getLoadout()?.stale).toBe(true);
	expect(select(store).getLoadout()?.error).toMatchObject({
		message: ErrorCode.ShipsRefitFailed,
		cause: { message: ErrorCode.ShipsInvalidResponse, isSafe: false },
	});
	expect(select(store).getLoadout()?.snapshot).toEqual(bridge);
	api.mockResolvedValueOnce({ ...bridge, spares: [], cargo_used: 0 });
	fireEvent.click(button('Refresh'));
	expect(await screen.findByText(/No compatible spares/)).toBeVisible();
	expect(screen.queryByText('Discard')).toBeNull();
});

it('reconciles an open hold after a lost swap response and a manual refresh', async () => {
	const next = swappedDrive();
	const beforeCargo = cargoFor(bridge);
	const afterCargo = cargoFor(next);
	api.mockResolvedValueOnce(bridge).mockResolvedValueOnce(beforeCargo);
	await preview();
	render(<ShipCargo />);
	expect(
		await screen.findByRole('row', { name: /DR-705 Boost/ })
	).toBeVisible();

	// The first recovery read can reach Origin before the exchange commits.
	api.mockRejectedValueOnce(
		new Error('Connection lost')
	).mockResolvedValueOnce(beforeCargo);
	fireEvent.click(button('Swap drive'));
	expect(await screen.findByRole('alert')).toHaveTextContent(/unconfirmed/);
	await waitFor(() => expect(api).toHaveBeenCalledTimes(4));
	expect(button('Swap drive')).toBeDisabled();

	api.mockImplementation(async ({ path }) =>
		path?.endsWith('/cargo-items') ? afterCargo : next
	);
	fireEvent.click(button('Refresh'));
	expect(
		await screen.findByRole('button', { name: /^Drive, DR-705/ })
	).toBeVisible();
	expect(
		await screen.findByRole('row', { name: /DR-505 Standard/ })
	).toBeVisible();
	expect(screen.queryByRole('row', { name: /DR-705 Boost/ })).toBeNull();
	expect(api).toHaveBeenCalledTimes(6);
});

it('drops cached cargo on an unconfirmed swap and reloads on the next visit', async () => {
	api.mockResolvedValueOnce(bridge).mockResolvedValueOnce(cargoFor(bridge));
	await preview();
	const cargo = render(<ShipCargo />);
	await screen.findByRole('row', { name: /DR-705 Boost/ });
	cargo.unmount();
	api.mockRejectedValueOnce(new Error('Connection lost'));
	fireEvent.click(button('Swap drive'));
	await screen.findByRole('alert');
	expect(select(store).getCargo()).toBeNull();
	const next = swappedDrive();
	api.mockResolvedValueOnce(next);
	fireEvent.click(button('Refresh'));
	await screen.findByRole('button', { name: /^Drive, DR-705/ });
	expect(api).toHaveBeenCalledTimes(4);
	api.mockResolvedValueOnce(cargoFor(next));
	render(<ShipCargo />);
	expect(
		await screen.findByRole('row', { name: /DR-505 Standard/ })
	).toBeVisible();
	expect(api).toHaveBeenCalledTimes(5);
});

it('ignores a late cargo response started before a manual refresh', async () => {
	let finish!: (items: ShipCargoItem[]) => void;
	api.mockReturnValueOnce(
		new Promise<ShipCargoItem[]>((resolve) => {
			finish = resolve;
		})
	);
	const oldRead = dispatch(store).loadCargo(17);
	const next = swappedDrive();
	api.mockResolvedValueOnce(next).mockResolvedValueOnce(cargoFor(next));
	await dispatch(store).loadInventory(17, true);
	await dispatch(store).loadCargo(17);
	finish(cargoFor(bridge));
	await oldRead;
	expect(select(store).getCargo()?.items).toEqual(cargoFor(next));
});

it('rejects missing, foreign, duplicate and stale responses before updating ship data', async () => {
	api.mockResolvedValueOnce({ ...bridge, fitted: bridge.fitted.slice(1) })
		.mockResolvedValueOnce({ ...bridge, ship: { ...bridge.ship, id: 19 } })
		.mockResolvedValueOnce({
			...bridge,
			spares: [...bridge.spares, ...bridge.spares],
		})
		.mockResolvedValueOnce({
			...bridge,
			ship: { ...bridge.ship, updated_at: '2020-01-01' },
		})
		.mockResolvedValueOnce(bridge);
	render(<LiveLoadout />);
	for (let i = 0; i < 4; i++) {
		expect(await screen.findByRole('alert')).toBeVisible();
		expect(select(store).getLoadout()?.snapshot).toBeUndefined();
		fireEvent.click(button('Refresh'));
	}
	expect(await screen.findByText('Fitted performance')).toBeVisible();
});

it('ignores Outfit keystrokes both on the page and inside a search field', async () => {
	api.mockResolvedValueOnce(bridge);
	render(
		<>
			<LiveLoadout />
			<input type="search" />
		</>
	);
	await screen.findByText('Fitted performance');
	for (const target of [screen.getByRole('searchbox'), window]) {
		for (const key of 'OUTFIT') {
			fireEvent.keyDown(target, { key });
		}
		expect(api).toHaveBeenCalledTimes(1);
		expect(screen.getByText('Fitted performance')).toBeVisible();
	}
});

it('prevents swapping a cargo component when the hold is already over capacity', async () => {
	api.mockResolvedValueOnce({ ...bridge, cargo_used: 210 });
	await preview();
	expect(screen.getByText(/^Cargo /)).toHaveTextContent(
		'Cargo 195 / 185 m³ · 10 m³ over'
	);
	expect(button('Swap drive')).toBeDisabled();
	expect(api).toHaveBeenCalledTimes(1);
});

it('uses current power and reserves internal volume for auxiliary equipment', () => {
	const slow = readouts(presets.Utility, 'efficiency', 300, 12);
	expect(slow.speed).toBeCloseTo(11.76);
	expect(slow.recharge).toBe(5);
	expect(slow.cargo).toBe(188);
	const fast = readouts(presets.Utility, 'overdrive', 300, 0);
	expect(fast.speed).toBeCloseTo(31.2);
	expect(fast.sensors).toBe(6.5);
	expect(fast.recharge).toBe(13);
});

it('reuses the same ship snapshot across routes and reloads after invalidation', async () => {
	api.mockResolvedValue(bridge);
	const first = render(<LiveLoadout />);
	await screen.findByText('Fitted performance');
	first.unmount();
	const second = render(<LiveLoadout />);
	await screen.findByText('Fitted performance');
	expect(api).toHaveBeenCalledTimes(1);
	second.unmount();
	dispatch(store).invalidateInventory();
	render(<LiveLoadout />);
	await screen.findByText('Fitted performance');
	expect(api).toHaveBeenCalledTimes(2);
});

it('does not replace newer inventory when a previous route finishes loading late', async () => {
	let finish!: (data: LoadoutSnapshot) => void;
	api.mockReturnValueOnce(
		new Promise<LoadoutSnapshot>((resolve) => {
			finish = resolve;
		})
	);
	const original = dispatch(store).loadInventory(17);
	dispatch(store).invalidateInventory();
	const current = { ...bridge, revision: 'b'.repeat(64), spares: [] };
	api.mockResolvedValueOnce(current);
	await dispatch(store).loadInventory(17);
	finish(bridge);
	await original;
	expect(select(store).getLoadout()?.snapshot).toEqual(current);
});
