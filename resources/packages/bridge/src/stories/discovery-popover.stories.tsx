import { useEffect, useId, useRef, useState } from 'react';
import type { Meta, StoryObj } from '@storybook/react-vite';
import type { SystemDiscovery } from '@helm/actions';
import type { LcarsTone } from '@helm/ui';
import { DiscoveryPopover } from '../components/discovery-popover';
import '../components/system-discoveries.css';

interface Args {
	find: SystemDiscovery;
	tone: LcarsTone;
}
function PopoverExample({ find, tone }: Args) {
	const observationId = useId();
	const [anchor, setAnchor] = useState<HTMLButtonElement | null>(null);
	const [open, setOpen] = useState(false);
	const timer = useRef<ReturnType<typeof setTimeout>>();
	function cancelClose() {
		clearTimeout(timer.current);
	}
	function show() {
		cancelClose();
		setOpen(true);
	}
	function hide() {
		cancelClose();
		timer.current = setTimeout(() => setOpen(false), 150);
	}
	useEffect(() => () => clearTimeout(timer.current), []);
	return (
		<div style={{ padding: '180px 80px' }}>
			<button
				ref={setAnchor}
				type="button"
				aria-describedby={open ? observationId : undefined}
				onMouseEnter={show}
				onMouseLeave={hide}
				onFocus={show}
				onBlur={hide}
				onKeyDown={(event) => {
					if (event.key === 'Escape') {
						cancelClose();
						setOpen(false);
					}
				}}
			>
				Observation
			</button>
			{open && anchor && (
				<DiscoveryPopover
					id={observationId}
					find={find}
					anchor={anchor}
					tone={tone}
					onClose={() => setOpen(false)}
					onEnter={cancelClose}
					onLeave={hide}
				/>
			)}
		</div>
	);
}
const meta = {
	title: 'Exploration/Discovery Popover',
	parameters: { layout: 'centered' },
	args: {
		tone: 'lilac',
		find: {
			key: 'saturn',
			kind: 'planet',
			label: 'Planet 6',
			details: { type: 'gas-giant', orbit_au: 9.537, ringed: 1 },
			discovered_at: '2026-12-02T21:00:00Z',
		},
	},
	argTypes: {
		tone: { control: 'select', options: ['lilac', 'gold', 'orange'] },
	},
	render: (args) => <PopoverExample {...args} />,
} satisfies Meta<Args>;
export default meta;
type Story = StoryObj<typeof meta>;
export const RingedPlanet: Story = {};
export const AsteroidBelt: Story = {
	args: {
		find: {
			key: 'belt',
			kind: 'belt',
			label: 'Asteroid belt 1',
			details: { type: 'rocky', inner_au: 2.1, outer_au: 3.3 },
			discovered_at: '2026-12-02T21:00:00Z',
		},
	},
};
export const WithoutDate: Story = {
	args: {
		find: {
			key: 'planet',
			kind: 'planet',
			label: 'Planet 1',
			details: { type: 'terrestrial', orbit_au: 1 },
		},
	},
};
