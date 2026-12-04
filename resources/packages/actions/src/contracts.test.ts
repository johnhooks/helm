import { expectTypeOf, it } from 'vitest';
import type { ShipAction } from './store/types';

it('keeps action-specific result fields separate while permitting retained awards on failure', () => {
	expectTypeOf<
		NonNullable<ShipAction<'mine'>['result']>
	>().not.toHaveProperty('items');
	expectTypeOf<
		NonNullable<ShipAction<'salvage'>['result']>
	>().not.toHaveProperty('survey_complete');
	expectTypeOf<
		NonNullable<ShipAction<'survey'>['result']>
	>().not.toHaveProperty('quantity');
	expectTypeOf<NonNullable<ShipAction<'mine'>['result']>>().toHaveProperty(
		'quantity'
	);
	expectTypeOf<NonNullable<ShipAction<'salvage'>['result']>>().toHaveProperty(
		'items'
	);
});
