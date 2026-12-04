import { __ } from '@wordpress/i18n';
import { Readout, SystemCell, SystemGrid } from '@helm/ui';
import { ActionFrame, StopSummary } from './action-frame';
import type { ExplorationCardProps } from './action-frame';

export function MiningCard(props: ExplorationCardProps<'mine'>) {
	const { action } = props;
	const result = action.result;
	const resource = result?.resource?.replaceAll('_', ' ');
	return (
		<ActionFrame {...props} title={__('Mining', 'helm')} tone="gold">
			{resource && (
				<p className="helm-exploration-card__target">{resource}</p>
			)}
			<SystemGrid columns={3} gap="sm">
				<SystemCell>
					<Readout
						label={__('Ore', 'helm')}
						value={result?.quantity ?? '—'}
						unit="units"
						tone="gold"
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('Left', 'helm')}
						value={result?.remaining_units ?? '—'}
						unit="units"
						tone="gold"
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('Paid', 'helm')}
						value={result?.spent_power ?? '—'}
						unit="MJ"
						tone="gold"
						size="sm"
					/>
				</SystemCell>
			</SystemGrid>
			<StopSummary action={action} />
		</ActionFrame>
	);
}
