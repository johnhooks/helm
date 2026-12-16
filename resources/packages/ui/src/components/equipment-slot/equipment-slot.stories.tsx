import { useState } from 'react';
import type { Meta, StoryObj } from '@storybook/react-vite';
import { LCARS_TONES } from '../../tones';
import { EquipmentSlot } from './equipment-slot';

const meta = {
	title: 'Controls/EquipmentSlot',
	component: EquipmentSlot,
	argTypes: {
		tone: { control: 'select', options: LCARS_TONES },
		icon: { control: false },
	},
	args: {
		label: 'Drive, DR-505 Standard',
		model: 'DR-505',
		icon: (
			<svg
				viewBox="0 0 24 24"
				stroke="currentColor"
				strokeWidth="1.6"
				fill="none"
			>
				<path d="M4 11 12 3 20 11M4 17 12 9 20 17M7 21 12 16 17 21" />
			</svg>
		),
		onSelect: () => {},
	},
} satisfies Meta<typeof EquipmentSlot>;
export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {
	render: function Interactive(args) {
		const [selected, setSelected] = useState(false);
		return (
			<EquipmentSlot
				{...args}
				style={{ width: 96 }}
				selected={selected}
				onSelect={() => setSelected(!selected)}
			/>
		);
	},
};

export const Tones: Story = {
	render: function States(args) {
		const [active, setActive] = useState(1);
		return (
			<div
				style={{
					display: 'flex',
					flexWrap: 'wrap',
					alignItems: 'center',
					gap: 32,
				}}
			>
				{(['coral', 'gold', 'teal', 'blue', 'lilac'] as const).map(
					(tone, index) => (
						<EquipmentSlot
							{...args}
							key={tone}
							tone={tone}
							style={{ width: index === 4 ? 44 : 88 }}
							selected={index === active}
							onSelect={() => setActive(index)}
							label={
								index === 1
									? 'Drive, DR-505 Standard, previewing DR-705 Boost'
									: args.label
							}
							preview={index === 1}
							model={index === 1 ? 'DR-705' : args.model}
						/>
					)
				)}
			</div>
		);
	},
};
