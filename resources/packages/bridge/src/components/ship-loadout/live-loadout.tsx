import { useEffect, useState } from '@wordpress/element';
import { useDispatch, useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatError } from '@helm/errors';
import { Button, TitleBar } from '@helm/ui';
import { useShip, store as ships } from '@helm/ships';
import type { FittedItem, Spare, LoadoutSnapshot } from '@helm/ships';
import { LoadoutDetails, useSelection } from './loadout-details';
import { slots } from './performance';
import type { Slot, Fit, Part } from './performance';

function part(item: FittedItem | Spare): Part {
	return {
		...item.product,
		inventoryId: item.id,
		condition: item.condition,
		life: item.life,
	};
}

function components(snapshot: LoadoutSnapshot) {
	const fitted = {} as Fit;
	let equipment = 0;
	for (const item of snapshot.fitted) {
		const slot = item.slot as Slot;
		if (slots.includes(slot)) {
			fitted[slot] = part(item);
		} else {
			equipment += item.product.footprint;
		}
	}
	return {
		fitted,
		equipment,
		parts: [...Object.values(fitted), ...snapshot.spares.map(part)],
	};
}

export function LiveLoadout({ busy = false }: { busy?: boolean }) {
	const { shipId, ship } = useShip();
	const selection = useSelection();
	const { loadInventory, refit } = useDispatch(ships);
	const cached = useSelect((select) => select(ships).getLoadout(), []);
	const updatingPower = useSelect(
		(select) => select(ships).isSubmitting(),
		[]
	);
	const pending = !!cached?.saving;
	const current = cached?.shipId === shipId ? cached : null;
	const error = current?.error;
	const loading = !current?.snapshot && !error;
	// Keep the viewer mounted during revalidation. Only a current, verified
	// snapshot may authorize a swap.
	const [previous, remember] = useState<LoadoutSnapshot>();
	const snapshot =
		current?.snapshot ??
		(loading && previous?.ship.id === shipId ? previous : undefined);
	const { slot: activeSlot, choice, setChoice } = selection;
	useEffect(() => {
		if (!current?.snapshot) {
			return;
		}
		remember(current.snapshot);
		if (
			choice &&
			!current.snapshot.spares.some(
				(item) =>
					String(item.id) === choice &&
					item.product.type === activeSlot
			)
		) {
			setChoice(undefined);
		}
	}, [activeSlot, choice, current?.snapshot, setChoice]);
	useEffect(() => {
		if (!current && !pending) {
			loadInventory(shipId);
		}
	}, [current, pending, shipId, loadInventory]);
	function swap(slot: Slot, replacement: Part) {
		return current?.snapshot && replacement.inventoryId !== undefined
			? refit(current.snapshot, slot, replacement.inventoryId)
			: Promise.resolve(false);
	}
	const aboard = snapshot?.spares.length ?? 0;
	let blocked = error ? __('Refresh before swapping.', 'helm') : undefined;
	if (updatingPower) {
		blocked = __('Updating power mode…', 'helm');
	}
	if (busy || ship.current_action_id || snapshot?.ship.current_action_id) {
		blocked = __('Ship busy. Preview only.', 'helm');
	}
	if (loading) {
		blocked = __('Refreshing ship systems…', 'helm');
	}
	return (
		<section className="fit-loadout fit-live">
			<TitleBar variant="page" title={__('Meridian loadout', 'helm')}>
				<div className="fit-status">
					{error && (
						<span role="alert">{formatError(error).detail}</span>
					)}
					{loading && (
						<span role="status">
							{__('Loading ship systems…', 'helm')}
						</span>
					)}
					{snapshot && !loading && !error && (
						<span role="status">
							{snapshot.ship.power_mode} power ·{' '}
							{sprintf(
								/* translators: %d: number of components in cargo. */
								_n(
									'%d spare aboard',
									'%d spares aboard',
									aboard,
									'helm'
								),
								aboard
							)}
						</span>
					)}
					{error && (
						<Button
							variant="ghost"
							size="sm"
							disabled={pending}
							onClick={() => loadInventory(shipId, true)}
						>
							{__('Refresh', 'helm')}
						</Button>
					)}
				</div>
			</TitleBar>
			{snapshot && (
				<LoadoutDetails
					selection={selection}
					{...components(snapshot)}
					volume={snapshot.volume}
					cargoUsed={snapshot.cargo_used}
					mode={snapshot.ship.power_mode}
					blocked={blocked}
					pending={pending}
					onSwap={swap}
				/>
			)}
		</section>
	);
}
