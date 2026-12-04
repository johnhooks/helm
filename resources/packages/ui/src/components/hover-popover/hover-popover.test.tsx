import { useState } from 'react';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it } from 'vitest';
import { HoverPopover } from './hover-popover';

function Example() {
	const [anchor, setAnchor] = useState<HTMLButtonElement | null>(null);
	return (
		<>
			<button
				ref={setAnchor}
				aria-describedby={anchor ? 'observation' : undefined}
			>
				Planet 6
			</button>
			{anchor && (
				<HoverPopover
					id="observation"
					anchor={anchor}
					onClose={() => {}}
					onEnter={() => {}}
					onLeave={() => {}}
				>
					<header>Planet 6</header>
					<dl>
						<dt>Type</dt>
						<dd>gas giant</dd>
						<dt>Orbit</dt>
						<dd>9.537 AU</dd>
					</dl>
				</HoverPopover>
			)}
		</>
	);
}

it('describes the focused anchor with the full observation without moving focus into a dialog', async () => {
	render(<Example />);
	const user = userEvent.setup();
	await user.tab();
	const anchor = screen.getByRole('button', { name: 'Planet 6' });
	expect(anchor).toHaveFocus();
	expect(anchor).toHaveAttribute(
		'aria-describedby',
		screen.getByRole('tooltip').id
	);
	expect(anchor).toHaveAccessibleDescription(
		/Planet 6.*gas giant.*9\.537 AU/
	);
});
