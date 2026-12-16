import { useEffect } from 'react';
import { useDispatch, useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { log } from '@helm/core';
import { formatError } from '@helm/errors';
import { store, useShip, type ShipCargoItem } from '@helm/ships';
import { Button, TitleBar } from '@helm/ui';
import './ship-cargo.css';

export function ShipCargo() {
	const { shipId } = useShip();
	const { loadCargo } = useDispatch(store);
	const cargo = useSelect((select) => select(store).getCargo(), []);
	const current = cargo?.shipId === shipId ? cargo : null;
	useEffect(() => {
		if (!current) {
			loadCargo(shipId);
		}
	}, [current, shipId, loadCargo]);
	useEffect(() => {
		if (current?.error) {
			log.error('ships.cargo_failed', {
				ship_id: shipId,
				error: current.error,
			});
		}
	}, [current, shipId]);
	return (
		<CargoManifest
			items={current?.items}
			error={current?.error && formatError(current.error).detail}
			retry={() => loadCargo(shipId, true)}
		/>
	);
}

export function CargoManifest({
	items,
	error,
	retry,
}: {
	items?: ShipCargoItem[];
	error?: string;
	retry: () => void;
}) {
	const count = items?.reduce((total, item) => total + item.quantity, 0);
	const showLife = items?.some((item) => item.life !== null);
	return (
		<section className="helm-cargo">
			<TitleBar variant="page" title={__('Cargo', 'helm')}>
				{count !== undefined && (
					<span>
						{sprintf(
							/* translators: %d: total quantity of cargo in the hold. */
							_n(
								'%d unit aboard',
								'%d units aboard',
								count,
								'helm'
							),
							count
						)}
					</span>
				)}
			</TitleBar>
			{error && (
				<div role="alert">
					{error}
					<Button size="sm" variant="ghost" onClick={retry}>
						{__('Retry', 'helm')}
					</Button>
				</div>
			)}
			{!error && !items && (
				<p role="status">{__('Loading cargo…', 'helm')}</p>
			)}
			{items?.length === 0 && <p>{__('Hold empty.', 'helm')}</p>}
			{items && items.length > 0 && (
				<table aria-label={__('Cargo manifest', 'helm')}>
					<thead>
						<tr>
							<th scope="col">{__('Item', 'helm')}</th>
							{showLife && (
								<th scope="col">
									{__('Service life', 'helm')}
								</th>
							)}
							<th scope="col">{__('Quantity', 'helm')}</th>
						</tr>
					</thead>
					<tbody>
						{items.map((item) => (
							<tr key={item.inventory_id}>
								<th scope="row">{item.label}</th>
								{showLife && <td>{item.life ?? '—'}</td>}
								<td>{item.quantity}</td>
							</tr>
						))}
					</tbody>
				</table>
			)}
		</section>
	);
}
