import { useEffect, useState } from 'react';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { ErrorCode, HelmError, log } from '@helm/core';
import { store as actionsStore } from '@helm/actions';
import { fetchShipCargo, useShip } from '@helm/ships';
import type { ShipCargoItem } from '@helm/ships';
import { Button, Disclosure, Panel } from '@helm/ui';

export function ShipCargo() {
	const { shipId } = useShip();
	const [open, setOpen] = useState(false);
	const [revision, setRevision] = useState(0);
	const [state, setState] = useState<{
		shipId: number;
		items?: ShipCargoItem[];
		error?: HelmError;
	}>();
	const latest = useSelect(
		(select) =>
			select(actionsStore)
				.getActions(shipId)
				.find(
					(action) =>
						action.type === 'mine' || action.type === 'salvage'
				) ?? null,
		[shipId]
	);
	useEffect(() => {
		if (!open) {
			return;
		}
		const controller = new AbortController();
		setState({ shipId });
		fetchShipCargo(shipId, controller.signal)
			.then((items) => {
				if (!controller.signal.aborted) {
					setState({ shipId, items });
				}
			})
			.catch(async (error: unknown) => {
				if (controller.signal.aborted) {
					return;
				}
				const failure = HelmError.safe(
					ErrorCode.ShipsInvalidResponse,
					__('Unable to load cargo.', 'helm'),
					await HelmError.asyncFrom(error)
				);
				if (!controller.signal.aborted) {
					log.error('ships.cargo_failed', {
						ship_id: shipId,
						error: failure,
					});
					setState({ shipId, error: failure });
				}
			});
		return () => controller.abort();
	}, [open, shipId, latest, revision]);
	const current = state?.shipId === shipId ? state : undefined;
	return (
		<Panel padding="xs">
			<Disclosure label={__('Cargo', 'helm')} onToggle={setOpen}>
				{open && (
					<>
						{current?.error && (
							<p role="alert">{current.error.detail}</p>
						)}
						{!current?.items && !current?.error && (
							<p role="status">{__('Loading cargo…', 'helm')}</p>
						)}
						{current?.items?.length === 0 && (
							<p>{__('Hold empty.', 'helm')}</p>
						)}
						{current?.items && current.items.length > 0 && (
							<ul>
								{current.items.map((item) => (
									<li key={item.inventory_id}>
										{item.quantity} × {item.label}
									</li>
								))}
							</ul>
						)}
						<Button
							size="sm"
							variant="ghost"
							onClick={() => setRevision((value) => value + 1)}
						>
							{__('Refresh cargo', 'helm')}
						</Button>
					</>
				)}
			</Disclosure>
		</Panel>
	);
}
