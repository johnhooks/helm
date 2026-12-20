// One authenticated call per invocation. Gameplay decisions belong to the pilot.
import { readFile } from 'node:fs/promises';
import process from 'node:process';

async function run(file, tool, input) {
	if (!file) {
		throw new Error('Supply a pilot connection file.');
	}
	const contents = await readFile(file, 'utf8');
	let connection;
	try {
		connection = JSON.parse(contents);
	} catch {
		throw new Error('Invalid pilot connection file.');
	}
	const { url, authorization } = connection;
	if (new URL(url).protocol !== 'https:' || !authorization) {
		throw new Error('Expected an HTTPS MCP connection with authorization.');
	}

	const headers = {
		Authorization: authorization,
		Accept: 'application/json, text/event-stream',
		'Content-Type': 'application/json',
	};
	let id = 0;
	async function rpc(method, params, notify = false) {
		const body = { jsonrpc: '2.0', method, params };
		if (!notify) {
			body.id = ++id;
		}
		const response = await fetch(url, {
			method: 'POST',
			headers,
			body: JSON.stringify(body),
			redirect: 'error',
			signal: AbortSignal.timeout(15000),
		});
		if (!response.ok) {
			throw new Error(`MCP ${method} returned HTTP ${response.status}.`);
		}
		const session = response.headers.get('Mcp-Session-Id');
		if (session) {
			headers['Mcp-Session-Id'] = session;
		}
		if (notify) {
			await response.text();
			return;
		}
		const { result, error } = await response.json();
		if (error || !result) {
			throw new Error(error?.message ?? 'Missing MCP result.');
		}
		return result;
	}

	const server = await rpc('initialize', {
		protocolVersion: '2025-06-18',
		capabilities: {},
		clientInfo: { name: 'helm-playtest', version: '1' },
	});
	headers['MCP-Protocol-Version'] = server.protocolVersion;
	await rpc('notifications/initialized', {}, true);

	if (!tool || tool === 'tools/list') {
		const { tools } = await rpc('tools/list', {});
		if (!input) {
			return tools.map(({ name }) => name);
		}
		const schema = tools.find(({ name }) => name === input);
		if (!schema) {
			throw new Error(`Unknown tool ${input}.`);
		}
		return schema;
	}
	const result = await rpc('tools/call', {
		name: tool,
		arguments: JSON.parse(input ?? '{}'),
	});
	const text = result.content?.[0]?.text;
	if (result.isError) {
		throw new Error(text ?? 'Helm rejected this call.');
	}
	return result.structuredContent ?? JSON.parse(text);
}

try {
	process.stdout.write(
		JSON.stringify(await run(...process.argv.slice(2))) + '\n'
	);
} catch (error) {
	process.stderr.write(error.message + '\n');
	process.exitCode = 1;
}
