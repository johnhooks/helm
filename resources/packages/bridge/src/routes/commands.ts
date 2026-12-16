import { useDispatch } from '@wordpress/data';
import { useEffect } from 'react';
import { useNavigate } from '@tanstack/react-router';

const views = [
	['map', 'Star map', '/', ['stars', 'bridge']],
	['systems', 'Ship systems', '/systems', ['power', 'shields', 'status']],
	['loadout', 'Loadout', '/loadout', ['equipment', 'components']],
	['cargo', 'Cargo', '/cargo', ['manifest', 'hold', 'inventory']],
	['timeline', 'Timeline', '/timeline', ['actions', 'ship log', 'history']],
] as const;

interface Commands {
	registerCommand: (item: {
		name: string;
		label: string;
		keywords: readonly string[];
		category: string;
		callback: (args: { close: () => void }) => void;
	}) => void;
	unregisterCommand: (name: string) => void;
}

export function registerViews(
	commands: Commands,
	open: (path: string) => void
) {
	for (const [name, label, path, keywords] of views) {
		commands.registerCommand({
			name: 'helm/' + name,
			label: 'Helm · ' + label,
			category: 'view',
			keywords,
			callback: ({ close }) => {
				close();
				open(path);
			},
		});
	}
	return () => {
		for (const [name] of views) {
			commands.unregisterCommand('helm/' + name);
		}
	};
}

export function useBridgeCommands() {
	const navigate = useNavigate();
	const commands = useDispatch('core/commands') as Commands | undefined;
	useEffect(() => {
		if (commands) {
			return registerViews(commands, (to) =>
				navigate({ to, search: true })
			);
		}
	}, [commands, navigate]);
}
