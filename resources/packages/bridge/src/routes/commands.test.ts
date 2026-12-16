import { expect, it, vi } from 'vitest';
import { createElement } from 'react';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { renderHook } from '@testing-library/react';
import { registerViews, useBridgeCommands } from './commands';

const navigate = vi.fn();
vi.mock('@tanstack/react-router', () => ({ useNavigate: () => navigate }));

it('registers all bridge views for the lifetime of the shell and closes the palette on activation', () => {
	const commands = { registerCommand: vi.fn(), unregisterCommand: vi.fn() };
	const open = vi.fn();
	const close = vi.fn();
	const cleanup = registerViews(commands, open);
	const items = commands.registerCommand.mock.calls.map(([item]) => item);
	for (const item of items) {
		item.callback({ close });
	}
	expect(open.mock.calls.flat()).toEqual([
		'/',
		'/systems',
		'/loadout',
		'/cargo',
		'/timeline',
	]);
	expect(close).toHaveBeenCalledTimes(5);
	cleanup();
	expect(commands.unregisterCommand.mock.calls.flat()).toEqual(
		items.map((item) => item.name)
	);
});

it('registers with the current WordPress registry and cleans up on unmount', () => {
	const registerCommand = vi.fn(() => ({ type: 'REGISTER' }));
	const unregisterCommand = vi.fn(() => ({ type: 'UNREGISTER' }));
	const registry = createRegistry({
		'core/commands': {
			reducer: () => null,
			actions: { registerCommand, unregisterCommand },
		},
	});
	const { rerender, unmount } = renderHook(useBridgeCommands, {
		wrapper: ({ children }) =>
			createElement(RegistryProvider, { value: registry }, children),
	});
	rerender();
	expect(registerCommand).toHaveBeenCalledTimes(5);
	expect(registerCommand).toHaveBeenCalledWith(
		expect.objectContaining({ name: 'helm/cargo', label: 'Helm · Cargo' })
	);
	unmount();
	expect(unregisterCommand).toHaveBeenCalledTimes(5);
});

it('allows the bridge to mount when WordPress has no command palette', () => {
	const { unmount } = renderHook(useBridgeCommands);
	unmount();
});
