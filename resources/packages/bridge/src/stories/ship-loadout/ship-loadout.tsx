import { Button, SelectControl, TitleBar } from '@helm/ui';
import { useState } from '@wordpress/element';
import {
	LoadoutDetails,
	useSelection,
} from '../../components/ship-loadout/loadout-details';
import type { Fit, Slot } from '../../components/ship-loadout/performance';
import { catalog, profiles, presets, volume } from './loadout';
import type { Profile } from './loadout';

const profileOptions = profiles.map((value) => ({ value, label: value }));
const parts = Object.values(catalog).flat();

export function ShipLoadout({
	initialProfile = 'Utility',
	initialSlot,
}: {
	initialProfile?: Profile;
	initialSlot?: Slot;
}) {
	const selection = useSelection(initialSlot);
	const [fits, setFits] = useState<Record<Profile, Fit>>(presets);
	const [profile, setProfile] = useState(initialProfile);
	return (
		<section
			className="fit-loadout fit-simulator"
			aria-label="Meridian loadout simulator"
		>
			<TitleBar variant="page" title="Meridian loadout">
				<span>Fit</span>
				<SelectControl
					className="fit-profile"
					aria-label="Fit"
					isSearchable={false}
					surface="base"
					tone="gold"
					options={profileOptions}
					value={profileOptions.find(
						(option) => option.value === profile
					)}
					onChange={(option) => {
						if (option) {
							setProfile(option.value);
							selection.setChoice(undefined);
						}
					}}
				/>
				<Button
					size="sm"
					variant="ghost"
					onClick={() => {
						setFits({ ...fits, [profile]: presets[profile] });
						selection.select(initialSlot);
					}}
				>
					Reset fit
				</Button>
			</TitleBar>
			<LoadoutDetails
				selection={selection}
				fitted={fits[profile]}
				parts={parts}
				mode="normal"
				volume={volume}
				onSwap={(key, part) =>
					setFits({
						...fits,
						[profile]: { ...fits[profile], [key]: part },
					})
				}
			/>
		</section>
	);
}
