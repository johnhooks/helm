import { useState } from 'react';
import type { Meta, StoryObj } from '@storybook/react-vite';
import { LcarsPanel } from './lcars-panel';

const meta = {
	title: 'Layout/LCARS Panel',
	component: LcarsPanel,
	args: { title: 'Astrometrics' },
	parameters: { layout: 'centered' },
} satisfies Meta<typeof LcarsPanel>;
export default meta;
type Story = StoryObj<typeof meta>;

function Example({
	title,
	compact = false,
}: {
	title: string;
	compact?: boolean;
}) {
	const [active, setActive] = useState('Ship');
	const views: Record<string, string> = {
		Ship: 'Holding at Sol',
		Route: 'Sol  /  Ross 128',
		System: 'Sol  /  System records',
	};
	return (
		<div
			style={{
				position: 'relative',
				width: compact ? 360 : 'min(94vw, 920px)',
				height: compact ? 540 : 610,
				background: '#050508',
			}}
		>
			<LcarsPanel
				title={title}
				controls={Object.keys(views).map((label) => (
					<button
						key={label}
						aria-pressed={active === label}
						onClick={() => setActive(label)}
					>
						{label}
					</button>
				))}
				footer={
					<button onClick={() => setActive('Ship')}>Reset</button>
				}
			>
				<strong>{views[active]}</strong>
			</LcarsPanel>
		</div>
	);
}
export const Bridge: Story = {
	render: ({ title }) => <Example title={title} />,
};
export const Compact: Story = {
	args: { title: 'Navigation' },
	render: ({ title }) => <Example title={title} compact />,
};
