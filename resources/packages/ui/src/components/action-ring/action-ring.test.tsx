import { render } from '@testing-library/react';
import { it, expect } from 'vitest';
import { ActionRing } from './action-ring';

it.each([0, 0.25, 0.5, 1])(
	'holds the measured sweep at %s when paused',
	(progress) => {
		const view = render(<ActionRing kind="scan" progress={progress} />);
		for (const paused of [false, true]) {
			view.rerender(
				<ActionRing kind="scan" progress={progress} paused={paused} />
			);
			expect(
				view.container.querySelector('[stroke-dasharray]')
			).toHaveAttribute('stroke-dasharray', `${progress * 100} 100`);
			expect(
				view.container.querySelector('.helm-action-ring__live circle')
			).toHaveAttribute('transform', `rotate(${progress * 360})`);
		}
	}
);

it.each([
	'transmit',
	'jump-target',
	'survey',
	'resources',
	'mine',
	'wrecks',
	'salvage',
] as const)('keeps %s independent of the clock fraction', (kind) => {
	const view = render(<ActionRing kind={kind} progress={0} />);
	const initial = view.container.innerHTML;
	view.rerender(<ActionRing kind={kind} progress={1} />);
	expect(view.container.innerHTML).toBe(initial);
});

it('aligns phase lock only from supplied progress and holds at the deadline', () => {
	const view = render(<ActionRing kind="jump" progress={0.5} />);
	expect(
		view.container
			.querySelector<HTMLElement>('[data-action="jump"]')
			?.style.getPropertyValue('--helm-lock-angle')
	).toBe('45deg');
	expect(view.container.querySelector('path[transform]')).toHaveAttribute(
		'transform',
		'rotate(45)'
	);
	view.rerender(<ActionRing kind="jump" paused progress={1} />);
	expect(view.container.querySelector('path[transform]')).toHaveAttribute(
		'transform',
		'rotate(0)'
	);
	expect(view.container.querySelector('.helm-action-ring')).toHaveAttribute(
		'data-paused',
		'true'
	);
});
