import type { ShipCargoItem } from '../cargo';
import type { LoadoutSnapshot } from '../loadout';
import type { HelmError } from '@helm/errors';
import { LinkRel } from '@helm/types';
import type {
	ShipState,
	SystemComponentResponse,
	WithRestLinks,
} from '@helm/types';

export interface LoadoutState {
	shipId: number;
	snapshot?: LoadoutSnapshot;
	error?: HelmError;
	saving?: boolean;
	stale?: boolean;
}
export interface CargoState {
	shipId: number;
	items?: ShipCargoItem[];
	error?: HelmError;
}

export type Action =
	| { type: 'SET_CARGO'; cargo: CargoState }
	| { type: 'SET_LOADOUT'; loadout: LoadoutState }
	| { type: 'INVALIDATE_INVENTORY'; loadout?: LoadoutState | null }
	| { type: 'RECEIVE_LOADOUT'; snapshot: LoadoutSnapshot; swapped: boolean }
	| { type: 'FETCH_SHIP_FINISHED'; ship: WithRestLinks<ShipState> }
	| { type: 'FETCH_SHIP_FAILED'; error: HelmError }
	| { type: 'FETCH_SYSTEMS_FINISHED'; systems: SystemComponentResponse[] }
	| { type: 'FETCH_SYSTEMS_FAILED'; error: HelmError }
	| { type: 'RECEIVE_SHIP'; ship: WithRestLinks<ShipState> }
	| { type: 'RECEIVE_SYSTEMS'; systems: SystemComponentResponse[] }
	| { type: 'RECEIVE_SHIP_STATE'; ship: WithRestLinks<ShipState> }
	| { type: 'EDIT_SHIP'; edits: Partial<ShipState> }
	| { type: 'PATCH_SHIP_START'; edits?: Partial<ShipState> }
	| { type: 'PATCH_SHIP_FINISHED'; ship: WithRestLinks<ShipState> }
	| { type: 'PATCH_SHIP_FAILED'; error: HelmError };

export interface SystemsState {
	systems: SystemComponentResponse[] | null;
	error: HelmError | null;
}

export interface EditsState {
	ship: Partial<ShipState> | null;
	isSubmitting: boolean;
	error: HelmError | null;
}

export interface State {
	loadout: LoadoutState | null;
	cargo: CargoState | null;
	shipState: WithRestLinks<ShipState> | null;
	shipError: HelmError | null;
	systems: SystemsState;
	edits: EditsState;
}

export type ShipEmbeds = {
	[LinkRel.Systems]?: Array<
		SystemComponentResponse[] | { code: string; message: string }
	>;
};

export type ShipResponse = WithRestLinks<ShipState> & {
	_embedded?: ShipEmbeds;
};
