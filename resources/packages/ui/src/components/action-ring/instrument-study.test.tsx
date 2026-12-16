import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it } from 'vitest';
import { ringColors, type RingAction } from './action-ring';
import { FieldRing, fieldReasons, fieldSources } from './field/field-ring';
import {
	RegisterRing,
	registerReasons,
	registerSources,
} from './register/register-ring';
import { InstrumentComparison } from './instrument-study';

const alternatives = [
	{
		name: 'Field',
		Ring: FieldRing,
		reasons: fieldReasons,
		sources: fieldSources,
	},
	{
		name: 'Register',
		Ring: RegisterRing,
		reasons: registerReasons,
		sources: registerSources,
	},
];

it.each(alternatives)(
	'$name measures only the sweep and phase lock',
	({ Ring }) => {
		for (const kind of Object.keys(ringColors) as RingAction[]) {
			const view = render(<Ring kind={kind} progress={0} paused />);
			const start = view.container.innerHTML;
			view.rerender(<Ring kind={kind} progress={1} paused />);
			expect(view.container.innerHTML !== start).toBe(
				kind === 'scan' || kind === 'jump'
			);
			view.unmount();
		}
	}
);
it('keeps the same inspection settings when switching from a comparison to a whole family', () => {
	const { container } = render(
		<InstrumentComparison families={alternatives} />
	);
	const byName = (name: string) => screen.getByRole('button', { name });
	fireEvent.click(byName('Phase lock · Ship'));
	expect(screen.getByText(registerReasons.jump)).toBeInTheDocument();
	expect(screen.getByText(fieldReasons.jump)).toBeInTheDocument();
	fireEvent.click(byName('Pause'));
	fireEvent.change(screen.getByRole('slider', { name: /Sweep/ }), {
		target: { value: '63' },
	});
	fireEvent.click(byName('Field'));
	expect(container.querySelectorAll('[data-paused="true"]')).toHaveLength(9);
	expect(
		container.querySelector('[data-action="scan"] [stroke-dasharray]')
	).toHaveAttribute('stroke-dasharray', '63 100');
	expect(screen.getByText(fieldReasons.mine)).toBeInTheDocument();
	expect(screen.queryByText(registerReasons.mine)).toBeNull();
});
