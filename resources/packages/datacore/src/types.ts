import type { NavNode, Star, StarNode, UserEdge } from '@helm/types';

export interface DatacoreOptions {
	namespace?: string;
	userId: number;
}

export interface KnownPathResult {
	reachable: boolean;
	direct: boolean;
	nodeIds: number[];
	edgeIds: number[];
	totalDistance: number;
	nextNodeId: number | null;
}

export type CacheReader = Pick<
	Datacore,
	| 'getMeta'
	| 'getPrivateNodes'
	| 'getNodeCounts'
	| 'getNodes'
	| 'getStarMap'
	| 'getUserEdges'
	| 'countUserEdges'
>;

export interface DatacoreRepositories {
	// Nodes
	insertNode: (node: NavNode) => Promise<void>;
	insertNodes: (nodes: NavNode[]) => Promise<void>;
	clearSystems: () => Promise<void>;
	clearPrivateNodes: () => Promise<void>;
	getPrivateNodes: () => Promise<NavNode[]>;
	getNodeCounts: () => Promise<{ nodes: number; waypoints: number }>;
	clearNodes: () => Promise<void>;
	getNode: (id: number) => Promise<NavNode | null>;
	getNodes: (ids: number[]) => Promise<NavNode[]>;

	// Stars
	insertStar: (star: Star) => Promise<void>;
	insertStars: (stars: Star[]) => Promise<void>;
	clearStars: () => Promise<void>;
	getStarMap: () => Promise<StarNode[]>;
	hasPrivateStars: () => Promise<boolean>;
	getStarsAtNode: (nodeId: number) => Promise<Star[]>;

	// User edges
	insertUserEdge: (edge: UserEdge) => Promise<void>;
	insertUserEdges: (edges: UserEdge[]) => Promise<void>;
	clearUserEdges: () => Promise<void>;
	countUserEdges: () => Promise<number>;
	getUserEdges: () => Promise<UserEdge[]>;
	getUserEdgesAtNode: (nodeId: number) => Promise<UserEdge[]>;
	hasUserEdgesAtNode: (nodeId: number) => Promise<boolean>;
	getConnectedNodeIds: (nodeId: number) => Promise<number[]>;
	hasDirectEdgeBetween: (
		fromNodeId: number,
		targetNodeId: number
	) => Promise<boolean>;
	findKnownPath: (
		fromNodeId: number,
		targetNodeId: number
	) => Promise<KnownPathResult>;

	// Meta
	getMeta: (key: string) => Promise<string | null>;
	setMeta: (key: string, value: string) => Promise<void>;

	resetNavigation: () => Promise<void>;
}

export interface Datacore extends DatacoreRepositories {
	readonly storage: 'indexeddb';

	// Coordinate network refreshes outside short database transactions.
	withSyncLock: <T>(fn: () => Promise<T>) => Promise<T>;
	observe: <T>(
		read: (reader: CacheReader, starsChanged: boolean) => Promise<T>,
		next: (value: T) => void,
		error: (cause: unknown) => void
	) => () => void;

	// Only await operations on tx. Finish network work before opening it.
	transaction: <T>(
		fn: (tx: DatacoreRepositories) => Promise<T>
	) => Promise<T>;
	close: () => Promise<void>;
}
