import { useId, useState } from 'react';
import type { Meta, StoryObj } from '@storybook/react-vite';
import { SelectControl } from '@helm/ui';
import { DraftScanCard } from './draft-scan-card';
import fixtures from './scan-preview-fixtures.json';
import './scan-draft-preview-experiments.css';

// Scenario controls stay outside the real card. Fixtures are read-only forecasts
// from the production PHP Preview service, sampled every thirty minutes.
interface PreviewProps {
	sensor: string;
	distance: number;
	narrow: boolean;
}
function ScanDraftPreviewExperiment({
	sensor,
	distance,
	narrow,
}: PreviewProps) {
	const [scenario, setScenario] = useState(`${sensor}:${distance}`);
	const inputId = useId();
	const scenarios = fixtures.cases.map((item) => ({
		value: `${item.sensor}:${item.distance}`,
		label: `${item.sensor.split('_')[0].toUpperCase()} · ${
			item.distance
		} ly`,
	}));
	const fixture = fixtures.cases.find(
		(item) => `${item.sensor}:${item.distance}` === scenario
	)!;
	return (
		<div
			className="scan-preview-experiment"
			style={{ width: narrow ? 320 : 380, maxWidth: '100%' }}
		>
			<div className="scan-preview-experiment__scenario">
				<label htmlFor={inputId}>Scenario</label>
				<SelectControl
					inputId={inputId}
					aria-label="Forecast scenario"
					options={scenarios}
					value={scenarios.find((item) => item.value === scenario)}
					onChange={(option) => {
						if (option) {
							setScenario(option.value);
						}
					}}
					isSearchable={false}
					tone="lilac"
					size="sm"
				/>
			</div>
			<DraftScanCard
				key={scenario}
				draft={{
					type: 'scan_route',
					params: { source_node_id: 1, target_node_id: 2 },
				}}
				targetName={`${fixture.distance} ly target`}
				preview={fixture.preview}
				isSubmitting={false}
				onCancel={() => {}}
				onSubmit={() => {}}
			/>
			<p className="scan-preview-experiment__note">
				{fixture.sensor.split('_')[0].toUpperCase()} · Epoch-S · Nav 3 ·
				Normal · 100 MJ start · Production forecast fixture · No action
				submitted
			</p>
		</div>
	);
}
const meta = {
	title: 'Ship Actions/Experiments/Scan Draft Forecast',
	component: ScanDraftPreviewExperiment,
	parameters: { layout: 'padded' },
	render: (args) => (
		<ScanDraftPreviewExperiment
			key={`${args.sensor}:${args.distance}`}
			{...args}
		/>
	),
	args: { sensor: 'acu_mk1', distance: 2.4, narrow: false },
	argTypes: {
		sensor: {
			control: 'select',
			options: ['dsc_mk1', 'vrs_mk1', 'acu_mk1'],
		},
		distance: { control: 'select', options: [0.5, 2.4, 6.5, 8] },
	},
} satisfies Meta<typeof ScanDraftPreviewExperiment>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Nearby: Story = {};
export const Distant: Story = { args: { distance: 6.5 } };
export const Narrow: Story = { args: { distance: 6.5, narrow: true } };
