import { useState } from 'react';
import type { Meta, StoryObj } from '@storybook/react-vite';
import {
	GameShell,
	ActivityNotice,
	ActivitySummary,
	ShipInstrument,
} from './game-shell';
import { TitleBar } from '../title-bar';
import { Button } from '../button/button';

const meta = {
	title: 'Layout/GameShell',
	component: GameShell,
	args: { children: null },
} satisfies Meta<typeof GameShell>;
export default meta;
type Story = StoryObj<typeof meta>;
const instrument = (power: number) => (
	<ShipInstrument
		power={power}
		maximum={100}
		systems={(content) => <a href="#systems">{content}</a>}
		loadout={(content) => <a href="#loadout">{content}</a>}
	/>
);
export const PageHeading: Story = {
	args: {
		children: (
			<TitleBar variant="page" title="Meridian loadout">
				Normal power · 3 spares aboard
			</TitleBar>
		),
		controls: instrument(85),
	},
};
export const Draft: Story = {
	args: {
		children: (
			<>
				<div>{instrument(85)}</div>
				<ActivitySummary
					stamp="Draft"
					title="Jump · Vega"
					detail="3 legs"
					tone="blue"
				>
					<a href="#timeline">Review</a>
				</ActivitySummary>
			</>
		),
	},
};
export const Running: Story = {
	args: {
		children: (
			<ActivitySummary
				stamp="Next update · 12m"
				title="Route scan · Deneb"
				detail="2 confirmed legs · Sweep 62%"
				tone="lilac"
			>
				<a href="#timeline">Timeline</a>
			</ActivitySummary>
		),
	},
};
export const Notice: Story = {
	render: function Example() {
		const [show, setShow] = useState(true);
		return (
			<GameShell
				notification={
					show && (
						<ActivityNotice onDismiss={() => setShow(false)}>
							<a href="#timeline">
								<ActivitySummary
									stamp="Timeline"
									title="Arrived at Vega"
									tone="blue"
								/>
							</a>
						</ActivityNotice>
					)
				}
				controls={
					<>
						<a href="#map">‹ Star map</a>
						{instrument(14)}
					</>
				}
				notice={
					<a href="#timeline">
						<ActivitySummary
							stamp="Next update · 12m"
							title="Route scan · Deneb"
							tone="lilac"
						/>
					</a>
				}
			>
				<div style={{ height: 180 }}>
					<Button onClick={() => setShow(true)}>
						Replay notification
					</Button>
				</div>
			</GameShell>
		);
	},
};
