import type { Meta, StoryObj } from '@storybook/react-vite';
import { DraftScanCard } from './draft-scan-card';
import preview from './scan-preview-fixture.json';

// One representative VRS forecast at 8 ly, sampled every thirty minutes.
// Production forecasts retain their full resolution.
function ScanDraftPreview({ narrow }: { narrow: boolean }) {
	return (
		<div
			style={{
				width: narrow ? 320 : 380,
				maxWidth: '100%',
				margin: '0 auto',
			}}
		>
			<DraftScanCard
				draft={{
					type: 'scan_route',
					params: { source_node_id: 1, target_node_id: 2 },
				}}
				targetName="8 ly target"
				preview={preview}
				isSubmitting={false}
				onCancel={() => {}}
				onSubmit={() => {}}
			/>
		</div>
	);
}
const meta = {
	title: 'Ship Actions/Scan Draft Forecast',
	component: ScanDraftPreview,
	parameters: { layout: 'padded' },
	args: { narrow: false },
} satisfies Meta<typeof ScanDraftPreview>;
export default meta;
type Story = StoryObj<typeof meta>;
export const Default: Story = {};
export const Narrow: Story = { args: { narrow: true } };
