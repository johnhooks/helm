import type { HelmError } from '@helm/errors';
import type { Datacore, KnownPathResult } from '@helm/datacore';
import type { NavNode, StarNode, UserEdge } from '@helm/types';

export type Action =
	| { type: 'CACHE_RESET' }
	| {
			type: 'CACHE_READ';
			result: SyncResult | null;
			storage: Datacore['storage'];
	  }
	| {
			type: 'NAVIGATION_CHANGED';
			result: SyncResult;
			nodes?: StarNode[];
			userEdges: UserEdge[];
			edgeNodes: NavNode[];
	  }
	| { type: 'SYNC_START' }
	| { type: 'SYNC_FINISHED'; nodes: StarNode[]; syncResult: SyncResult }
	| { type: 'RECEIVE_ROUTE_NODES'; nodes: NavNode[] }
	| {
			type: 'USER_EDGE_GRAPH_SYNC_FINISHED';
			userEdges: UserEdge[];
			edgeNodes: NavNode[];
	  }
	| { type: 'RECEIVE_ADJACENCY'; key: string; adjacent: boolean }
	| { type: 'KNOWN_PATH_READ_FINISHED'; key: string; path: KnownPathResult }
	| { type: 'SYNC_FAILED'; error: HelmError };

export interface SyncResult {
	origin?: string | null;
	digest?: string | null;
	nodes: number;
	stars: number;
	waypoints: number;
	edges: number;
	syncedAt: string;
}

export interface StarsState {
	byId: Record<number, StarNode>;
	syncStatus: 'idle' | 'syncing' | 'synced' | 'error';
	syncResult: SyncResult | null;
	error: HelmError | null;
}

export interface State {
	storage: Datacore['storage'] | null;
	stars: StarsState;
	graph: GraphState;
}

export interface GraphState {
	userEdges: UserEdge[] | null;
	edgeNodes: Record<number, NavNode>;
	adjacency: Record<string, boolean>;
	paths: Record<string, KnownPathResult>;
}
