import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import meta, { Preview } from './pioneer-view.stories';
import { PioneerView } from './pioneer-view';

const viewer = vi.hoisted(() => ({
	update: vi.fn(),
	setDrawing: vi.fn(),
	reset: vi.fn(),
	zoom: vi.fn(),
	dispose: vi.fn(),
}));
vi.mock('./renderer', () => ({ createViewer: () => viewer }));
afterEach(() => {
	vi.unstubAllGlobals();
	vi.clearAllMocks();
});

it('keeps the five module controls usable without WebGL', () => {
	vi.stubGlobal('WebGL2RenderingContext', undefined);
	const select = vi.fn();
	render(<PioneerView {...meta.args} onSelect={select} />);
	expect(screen.getAllByRole('button')).toHaveLength(5);
	expect(screen.queryByRole('radiogroup')).toBeNull();
	fireEvent.click(screen.getByRole('button', { name: /^Drive,/ }));
	expect(select).toHaveBeenCalledWith('drive');
});
it('updates the existing viewer during previews and releases it on exit', async () => {
	vi.stubGlobal('WebGL2RenderingContext', class {});
	const page = render(<PioneerView {...meta.args} />);
	await screen.findByRole('button', { name: 'Zoom in' });
	expect(
		screen.getByRole('img', { name: /^Meridian\./ })
	).toBeInTheDocument();
	page.rerender(
		<PioneerView {...meta.args} {...Preview.args} selected="core" />
	);
	expect(screen.getByRole('button', { name: /previewing/ })).toHaveAttribute(
		'aria-pressed',
		'true'
	);
	expect(viewer.update).toHaveBeenLastCalledWith(
		Preview.args!.slots,
		'core',
		undefined
	);
	expect(viewer.setDrawing).toHaveBeenLastCalledWith(true);
	fireEvent.click(screen.getByRole('radio', { name: 'Lit' }));
	expect(viewer.setDrawing).toHaveBeenLastCalledWith(false);
	fireEvent.click(screen.getByRole('radio', { name: 'Drawing' }));
	expect(viewer.setDrawing).toHaveBeenLastCalledWith(true);
	expect(viewer.reset).not.toHaveBeenCalled();
	expect(viewer.dispose).not.toHaveBeenCalled();
	fireEvent.click(screen.getByRole('button', { name: 'Reset view' }));
	expect(viewer.reset).toHaveBeenCalledOnce();
	page.unmount();
	expect(viewer.dispose).toHaveBeenCalledOnce();
});

it('shows only the module controls when a product has no physical model', () => {
	vi.stubGlobal('WebGL2RenderingContext', class {});
	const slots = {
		...meta.args.slots,
		core: { ...meta.args.slots.core, slug: 'future_core' },
	};
	render(<PioneerView {...meta.args} slots={slots} />);
	expect(screen.queryByRole('img', { name: /Drag/ })).toBeNull();
	expect(screen.getAllByRole('button')).toHaveLength(5);
	expect(screen.queryByRole('radiogroup')).toBeNull();
});

it('releases graphics on context loss and keeps the current comparison', async () => {
	vi.stubGlobal('WebGL2RenderingContext', class {});
	render(<PioneerView {...meta.args} {...Preview.args} selected="core" />);
	await screen.findByRole('button', { name: 'Zoom in' });
	fireEvent(
		screen.getByRole('img', { name: /Drag/ }),
		new Event('webglcontextlost')
	);
	expect(viewer.dispose).toHaveBeenCalledOnce();
	expect(screen.getByRole('button', { name: /previewing/ })).toHaveAttribute(
		'aria-pressed',
		'true'
	);
});
