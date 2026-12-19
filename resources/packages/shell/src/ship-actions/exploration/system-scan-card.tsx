import { __ } from '@wordpress/i18n';
import {
	formatScanPower,
	isActive,
	surveyCoverage,
	systemFindCounts,
} from '@helm/actions';
import type { FlightReading } from '@helm/ui';
import { ActionFrame, type ExplorationCardProps } from './action-frame';
import { Findings } from './findings';

export function SystemScanCard(props: ExplorationCardProps<'survey'>) {
	const { action } = props;
	const focus = action.params.focus ?? 'survey';
	const result = action.result;
	const readings: FlightReading[] = [];
	const draw = result?.power_per_hour;
	if (isActive(action) && draw !== undefined) {
		readings.push({
			label: __('Draw', 'helm'),
			value: formatScanPower(draw),
			unit: 'MJ/HR',
			tone: 'gold',
		});
	}
	if (focus === 'survey') {
		const coverage = surveyCoverage(result);
		const count = result?.discoveries?.length;
		return (
			<ActionFrame
				{...props}
				readings={[
					{ label: __('New bodies', 'helm'), value: count ?? '—' },
					{
						label: __('Charted', 'helm'),
						value: coverage?.toFixed(1) ?? '—',
						unit: '%',
					},
					...readings,
				]}
			/>
		);
	}
	const finds = result?.discoveries;
	const counts = finds && systemFindCounts(finds);
	return (
		<ActionFrame
			{...props}
			readings={[
				{
					label: __('Deposits', 'helm'),
					value: counts?.deposits ?? '—',
					tone: 'gold',
				},
				{
					label: __('Wrecks', 'helm'),
					value: counts?.wrecks ?? '—',
					tone: 'teal',
				},
				{
					label: __('Mineral study', 'helm'),
					value: result?.resource_work?.toFixed(2) ?? '—',
					unit: 'H',
					tone: 'gold',
				},
				{
					label: __('Wreck study', 'helm'),
					value: result?.salvage_work?.toFixed(2) ?? '—',
					unit: 'H',
					tone: 'teal',
				},
				...readings,
			]}
			detailsLabel={__('Findings', 'helm')}
		>
			{finds && finds.length > 0 && <Findings finds={finds} />}
		</ActionFrame>
	);
}
