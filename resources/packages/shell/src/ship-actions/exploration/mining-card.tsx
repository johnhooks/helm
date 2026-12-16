import { __ } from '@wordpress/i18n';
import { FlightReadings } from '@helm/ui';
import { ActionFrame, type ExplorationCardProps } from './action-frame';

export function MiningCard(props: ExplorationCardProps<'mine'>) {
	const { action } = props;
	const result = action.result;
	const resource = result?.resource?.replaceAll('_', ' ');
	return (
		<ActionFrame
			{...props}
			systemName={
				resource
					? `${props.systemName} · ${resource}`
					: props.systemName
			}
			readings={[
				{ label: __('Ore', 'helm'), value: result?.quantity ?? '—' },
				{
					label: __('Left', 'helm'),
					value: result?.remaining_units ?? '—',
				},
			]}
		>
			{result?.completed_cycles !== undefined && (
				<FlightReadings
					readings={[
						{
							label: __('Cycles', 'helm'),
							value: result.completed_cycles,
						},
						...(action.params.quantity !== undefined
							? [
									{
										label: __(
											'Requested per cycle',
											'helm'
										),
										value: action.params.quantity,
									},
							  ]
							: []),
					]}
				/>
			)}
		</ActionFrame>
	);
}
