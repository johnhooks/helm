import type { NavNode, StarNode } from '@helm/types';

// Async reads may outlive the pilot or Origin they started under.
export function captureNavigationScope() {
	const { userId, datacoreNamespace } = window.helm.settings;
	return () =>
		window.helm.settings.userId === userId &&
		window.helm.settings.datacoreNamespace === datacoreNamespace;
}

export function createGraphReadKey(
	fromNodeId: number,
	targetNodeId: number
): string {
	return `${fromNodeId}:${targetNodeId}`;
}

export function getNodeName(node: StarNode | NavNode): string {
	if ('title' in node) {
		return node.title;
	}

	if (node.type === 'waypoint') {
		return `Waypoint #${node.id}`;
	}

	return `Node #${node.id}`;
}
