declare module 'wa-sqlite/src/examples/AccessHandlePoolVFS.js' {
	export class AccessHandlePoolVFS {
		name: string;
		isReady: Promise<void>;
		constructor(directoryPath?: string);
		close(): Promise<void>;
	}
}

declare module 'wa-sqlite/src/examples/MemoryVFS.js' {
	export interface MemoryVFS {
		close(): void;
	}
}
