const icons = {
	nav: 'M12 2 3 21l9-5 9 5Z M12 16V9',
	sensor: 'M12 12 21 3M15 3a9.5 9.5 0 1 0 6 6M12 7a5 5 0 1 0 5 5',
	core: 'M12 2 21 7V17L12 22 3 17V7Z M12 7 16.5 9.5V14.5L12 17 7.5 14.5V9.5Z',
	shield: 'M12 2 21 6Q21 17 12 22Q3 17 3 6Z M12 7V17',
	drive: 'M4 11 12 3 20 11M4 17 12 9 20 17M7 21 12 16 17 21',
};

export type SystemMount = keyof typeof icons;

export function SystemGlyph({ mount }: { mount: SystemMount }) {
	return (
		<svg
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="1.6"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
		>
			<path d={icons[mount]} />
		</svg>
	);
}
