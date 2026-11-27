export function createNavigationEdgeKey(
	fromNodeId: number,
	targetNodeId: number
): string {
	return `${fromNodeId}:${targetNodeId}`;
}
