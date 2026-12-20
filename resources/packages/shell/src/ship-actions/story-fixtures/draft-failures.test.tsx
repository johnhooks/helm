import { beforeEach, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { RegistryProvider } from '@wordpress/data';
import { ShipProvider } from '@helm/ships';
import { store, type DraftAction } from '@helm/actions';
import { createAction } from '@helm/actions/store/actions';
import { ErrorCode, HelmError } from '@helm/errors';
import { ShipLog } from '../../components/ship-log';
import preview from '../scan/scan-preview-fixture.json';
import { makeRegistry } from './action-store';

vi.mock('@wordpress/api-fetch', () => ({ default: vi.fn() }));
beforeEach(() => vi.mocked(apiFetch).mockReset());

function renderDraft(draft: DraftAction<'jump' | 'scan_route'>) {
	const registry = makeRegistry({ kind: draft.type, draft }, createAction);
	render(
		<RegistryProvider value={registry}>
			<ShipProvider shipId={42}>
				<ShipLog shipId={42} />
			</ShipProvider>
		</RegistryProvider>
	);
	return registry.select(store);
}

it('retains the jump itinerary and displays the recharge advice once', async () => {
	const user = userEvent.setup();
	const message =
		'Insufficient power to begin this jump (need 40.0 MJ, have 12.0 MJ). Wait for power to recharge.';
	const reason = { code: 'helm.ship.insufficient_power', message };
	vi.mocked(apiFetch).mockRejectedValueOnce(
		Response.json(
			{ ...reason, additional_errors: [reason] },
			{ status: 422 }
		)
	);
	const draft = {
		type: 'jump' as const,
		params: { from_node_id: 1, target_node_id: 7, route: [101, 102] },
	};
	const state = renderDraft(draft);
	await user.click(screen.getByRole('button', { name: 'Confirm' }));
	expect(await screen.findByText(message)).toBeVisible();
	expect(screen.getByRole('alert')).toHaveTextContent(
		'helm.actions.create_failed'
	);
	expect(
		screen.getByRole('list', { name: 'Jump itinerary' })
	).toHaveTextContent('Tau Ceti');
	expect(screen.getByRole('button', { name: 'Confirm' })).toBeEnabled();
	expect(state.getDraft()).toEqual(draft);
	expect(apiFetch).toHaveBeenCalledTimes(1);
});

it.each(['fetch_error', 'offline_error', 'invalid_json'])(
	'reports only uncertainty after %s without replaying the order',
	async (code) => {
		const user = userEvent.setup();
		const message = 'Could not get a valid response from the server.';
		vi.mocked(apiFetch).mockRejectedValueOnce({ code, message });
		const draft = {
			type: 'jump' as const,
			params: { from_node_id: 1, target_node_id: 7, route: [101, 102] },
		};
		const state = renderDraft(draft);
		await user.click(screen.getByRole('button', { name: 'Confirm' }));
		const alert = await screen.findByRole('alert');
		expect(alert).toHaveTextContent(
			'Ship link could not confirm whether the order was accepted'
		);
		expect(alert).not.toHaveTextContent(
			/failed to dispatch|retry|try again|valid response/i
		);
		expect(state.getCreateError()).toMatchObject({
			message: ErrorCode.ActionsUnconfirmed,
			cause: { message: code },
		});
		expect(state.getDraft()).toEqual(draft);
		expect(state.isCreating()).toBe(false);
		expect(apiFetch).toHaveBeenCalledTimes(1);
	}
);

it('retries a forecast before submission and hides diagnostics on a rejected scan', async () => {
	const user = userEvent.setup();
	const native = Object.assign(new Error('internal diagnostic'), {
		code: 'EIO',
	});
	vi.mocked(apiFetch)
		.mockRejectedValueOnce(native)
		.mockResolvedValueOnce(preview)
		.mockRejectedValueOnce(
			HelmError.safe('scan', 'Scan target unavailable', native)
		);
	const draft = {
		type: 'scan_route' as const,
		params: { source_node_id: 1, target_node_id: 7 },
	};
	const state = renderDraft(draft);
	expect(await screen.findByRole('alert')).toHaveTextContent(
		'Sensors failed to load the scan forecast'
	);
	expect(screen.getByRole('button', { name: 'Confirm' })).toBeDisabled();
	expect(screen.queryByText(/internal diagnostic/)).toBeNull();
	await user.click(screen.getByRole('button', { name: 'Retry forecast' }));
	await screen.findByRole('img', { name: /Estimated energy remaining/ });
	await user.click(screen.getByRole('button', { name: 'Confirm' }));
	expect(await screen.findByText('Scan target unavailable')).toBeVisible();
	expect(screen.queryByText(/internal diagnostic/)).toBeNull();
	expect(screen.getByRole('button', { name: 'Cancel' })).toBeEnabled();
	expect(state.getDraft()).toEqual(draft);
	expect(apiFetch).toHaveBeenCalledTimes(3);
});
