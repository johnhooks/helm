import { __ } from '@wordpress/i18n';
import { ActionFrame, type ExplorationCardProps } from './action-frame';

export function SalvageCard(props: ExplorationCardProps<'salvage'>) {
	const { action } = props;
	const result = action.result;
	const items = result?.items;
	return (
		<ActionFrame
			{...props}
			readings={[
				{ label: __('Gear', 'helm'), value: items?.length ?? '—' },
				{
					label: __('Cycles', 'helm'),
					value: result?.completed_cycles ?? '—',
				},
			]}
			detailsLabel={__('Recovered modules', 'helm')}
		>
			{items && items.length > 0 && (
				<ul className="helm-exploration-card__findings">
					{items.map((item) => (
						<li key={item.inventory_id}>
							<strong>{item.label}</strong>
						</li>
					))}
				</ul>
			)}
		</ActionFrame>
	);
}
