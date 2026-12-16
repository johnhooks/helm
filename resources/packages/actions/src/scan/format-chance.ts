// Keep small, possible discoveries distinct from impossible ones.
export function formatChance(chance: number) {
	return chance > 0 && chance < 0.001 ? '<0.1' : (chance * 100).toFixed(1);
}
