import apiFetch from '@wordpress/api-fetch';
import { dispatch } from '@wordpress/data';
import { store } from '@helm/ships';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { ShipCargo } from './ship-cargo';
import { clearEntries, getEntries, HelmError } from '@helm/core';

vi.mock('@wordpress/api-fetch');
const fetchCargo = vi.mocked(apiFetch);
vi.mock('@helm/ships', async (original) => ({
	...(await original<typeof import('@helm/ships')>()),
	useShip: () => ({ shipId: 42 }),
}));
beforeEach(() => {
	fetchCargo.mockReset();
	dispatch(store).invalidateInventory();
	clearEntries();
});
it('opens the manifest directly and updates when inventory is invalidated', async () => {
	fetchCargo.mockResolvedValue([
		{ inventory_id: 1, quantity: 10, label: 'Nickel ore', life: null },
		{ inventory_id: 2, quantity: 1, label: 'ACU Mk I', life: null },
	]);
	render(<ShipCargo />);
	expect(
		screen.getByRole('heading', { name: 'Cargo', level: 1 })
	).toBeVisible();
	expect(screen.queryByRole('button', { name: /refresh/i })).toBeNull();
	expect(
		await screen.findByRole('row', { name: 'Nickel ore 10' })
	).toBeVisible();
	expect(screen.getByRole('row', { name: 'ACU Mk I 1' })).toBeVisible();
	expect(fetchCargo).toHaveBeenCalledWith(
		expect.objectContaining({ path: '/helm/v1/ships/42/cargo-items' })
	);
	expect(screen.getByText('11 units aboard')).toBeVisible();
	fetchCargo.mockResolvedValueOnce([
		{ inventory_id: 3, label: 'Epoch-S', quantity: 1, life: 0 },
	]);
	act(() => {
		dispatch(store).invalidateInventory();
	});
	expect(
		await screen.findByRole('row', { name: 'Epoch-S 0 1' })
	).toBeVisible();
	expect(screen.queryByText('Nickel ore')).toBeNull();
	expect(fetchCargo).toHaveBeenCalledTimes(2);
});
it('shares an in-flight cargo read when leaving and returning to the route', async () => {
	fetchCargo.mockResolvedValue([]);
	const first = render(<ShipCargo />);
	first.unmount();
	render(<ShipCargo />);
	expect(await screen.findByText('Hold empty.')).toBeVisible();
	expect(fetchCargo).toHaveBeenCalledOnce();
});
it('keeps the cargo failure cause in diagnostics while showing a safe message', async () => {
	fetchCargo.mockRejectedValue({
		code: 'helm.cargo.denied',
		message: 'Backend permission detail',
		data: { status: 403 },
	});
	render(<ShipCargo />);
	expect(await screen.findByRole('alert')).toHaveTextContent(
		'Unable to load cargo.'
	);
	expect(screen.queryByText('Backend permission detail')).toBeNull();
	const failure = (
		getEntries().find((entry) => entry.message === 'ships.cargo_failed')
			?.data as { error: HelmError }
	).error;
	expect(failure).toBeInstanceOf(HelmError);
	expect(failure.cause).toMatchObject({
		message: 'helm.cargo.denied',
		data: { status: 403 },
	});
	fetchCargo.mockResolvedValueOnce([]);
	fireEvent.click(screen.getByRole('button', { name: 'Retry' }));
	expect(await screen.findByText('Hold empty.')).toBeVisible();
	expect(screen.queryByRole('button', { name: 'Retry' })).toBeNull();
});
