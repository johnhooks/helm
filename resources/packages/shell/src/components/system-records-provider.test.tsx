import { useState } from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import {
	SystemRecordsProvider,
	useSystemRecords,
} from './system-records-provider';

function MenuLauncher() {
	const records = useSystemRecords();
	const [visible, setVisible] = useState(true);
	return visible ? (
		<button
			onClick={() => {
				records?.openSystem(7, 'Tau Ceti');
				setVisible(false);
			}}
		>
			View system
		</button>
	) : null;
}

it('keeps records open after the launch control unmounts and closes normally', () => {
	render(
		<SystemRecordsProvider renderRecords={(id) => <p>System {id}</p>}>
			<MenuLauncher />
		</SystemRecordsProvider>
	);
	fireEvent.click(screen.getByRole('button', { name: 'View system' }));
	expect(screen.queryByRole('button', { name: 'View system' })).toBeNull();
	expect(
		screen.getByRole('dialog', { name: 'Tau Ceti · System records' })
	).toHaveClass('helm-lcars-modal--compact');
	expect(screen.getByRole('dialog')).toHaveTextContent('System 7');
	fireEvent.click(screen.getByRole('button', { name: 'Close modal' }));
	expect(screen.queryByRole('dialog')).toBeNull();
});

it('closes records and reveals the action draft when recovery is selected', () => {
	const onDraft = vi.fn();
	render(
		<SystemRecordsProvider
			onDraft={onDraft}
			renderRecords={(_id, draft) => (
				<button onClick={draft}>Mine</button>
			)}
		>
			<MenuLauncher />
		</SystemRecordsProvider>
	);
	fireEvent.click(screen.getByRole('button', { name: 'View system' }));
	fireEvent.click(screen.getByRole('button', { name: 'Mine' }));
	expect(onDraft).toHaveBeenCalledOnce();
	expect(screen.queryByRole('dialog')).toBeNull();
});

it('clears the source scan when records are subsequently opened without one', () => {
	function Launchers() {
		const records = useSystemRecords();
		return (
			<>
				<button onClick={() => records?.openSystem(7, 'Tau Ceti', 31)}>
					Scan
				</button>
				<button onClick={() => records?.openSystem(7, 'Tau Ceti')}>
					System
				</button>
			</>
		);
	}
	const renderRecords = vi.fn(() => <p>Known bodies</p>);
	render(
		<SystemRecordsProvider renderRecords={renderRecords}>
			<Launchers />
		</SystemRecordsProvider>
	);
	fireEvent.click(screen.getByRole('button', { name: 'Scan' }));
	expect(renderRecords).toHaveBeenLastCalledWith(7, expect.any(Function), 31);
	fireEvent.click(screen.getByRole('button', { name: 'Close modal' }));
	fireEvent.click(screen.getByRole('button', { name: 'System' }));
	expect(renderRecords).toHaveBeenLastCalledWith(
		7,
		expect.any(Function),
		undefined
	);
});
