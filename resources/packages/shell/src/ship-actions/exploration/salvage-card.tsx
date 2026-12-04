import { __ } from '@wordpress/i18n';
import { Disclosure, Readout, SystemCell, SystemGrid } from '@helm/ui';
import { ActionFrame, StopSummary } from './action-frame';
import type { ExplorationCardProps } from './action-frame';

export function SalvageCard(props: ExplorationCardProps<'salvage'>) {
	const { action } = props;
	const result = action.result;
	const items = result?.items;
	return (
		<ActionFrame {...props} title={__('Salvage', 'helm')} tone="orange">
			<SystemGrid columns={3} gap="sm">
				<SystemCell>
					<Readout
						label={__('Gear', 'helm')}
						value={items?.length ?? '—'}
						tone="orange"
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={__('Cycles', 'helm')}
						value={result?.completed_cycles ?? '—'}
						tone="orange"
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
			{items && items.length > 0 && (
				<Disclosure label={__('Recovered modules', 'helm')}>
					<ul className="helm-exploration-card__findings">
						{items.map((item) => (
							<li key={item.inventory_id}>
								<strong>{item.label}</strong>
							</li>
						))}
					</ul>
				</Disclosure>
			)}
			<StopSummary action={action} />
		</ActionFrame>
	);
}
