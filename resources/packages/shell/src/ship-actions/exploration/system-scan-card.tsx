import { __ } from '@wordpress/i18n';
import { formatScanPower, isActive, surveyCoverage } from '@helm/actions';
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
	const mining = focus === 'resources';
	const finds = result?.discoveries?.filter(
		(find) => find.kind === (mining ? 'deposit' : 'wreck')
	);
	let observed: number | undefined;
	if (
		finds &&
		mining &&
		finds.every(
			({ details }) => typeof details.remaining_units === 'number'
		)
	) {
		observed = finds.reduce(
			(sum, find) => sum + Number(find.details.remaining_units),
			0
		);
	}
	if (finds && !mining) {
		const known = finds.filter(
			({ details }) =>
				typeof details.module === 'string' && details.module.trim()
		).length;
		if (
			known ||
			finds.every(({ details }) => details.status === 'stripped')
		) {
			observed = known;
		}
	}
	return (
		<ActionFrame
			{...props}
			readings={[
				{
					label: mining ? __('Sites', 'helm') : __('Wrecks', 'helm'),
					value: finds?.length ?? '—',
				},
				{
					label: mining ? __('Ore', 'helm') : __('Gear', 'helm'),
					value: observed ?? '—',
				},
				...readings,
			]}
			detailsLabel={
				mining ? __('Deposits', 'helm') : __('Wreckage', 'helm')
			}
		>
			{finds && finds.length > 0 && <Findings finds={finds} />}
		</ActionFrame>
	);
}
