import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { LcarsModal } from './lcars-modal';

describe('LCARS modal', () => {
	it('keeps Helm theme tokens on the portal and closes with the close button', () => {
		const close = vi.fn();
		render(
			<LcarsModal title="System discoveries" onRequestClose={close}>
				Recorded findings
			</LcarsModal>
		);
		expect(screen.getByRole('dialog')).toHaveClass('helm-page-root');
		fireEvent.click(screen.getByRole('button', { name: 'Close modal' }));
		expect(close).toHaveBeenCalledOnce();
	});
	it('requests close on Escape while focused inside the modal', async () => {
		const close = vi.fn();
		render(
			<LcarsModal title="System discoveries" onRequestClose={close}>
				Recorded findings
			</LcarsModal>
		);
		const button = screen.getByRole('button', { name: 'Close modal' });
		button.focus();
		fireEvent.keyDown(button, { key: 'Escape', keyCode: 27 });
		await waitFor(() => expect(close).toHaveBeenCalledOnce());
	});
});

it('gives screen overlays an explicit return action', () => {
	const close = vi.fn();
	render(
		<LcarsModal
			title="Pioneer loadout"
			size="screen"
			closeLabel="Back to bridge"
			onRequestClose={close}
		>
			Ship systems
		</LcarsModal>
	);
	expect(
		screen.getByRole('heading', { name: 'Pioneer loadout' })
	).toBeInTheDocument();
	fireEvent.click(screen.getByRole('button', { name: 'Back to bridge' }));
	expect(close).toHaveBeenCalledOnce();
});
