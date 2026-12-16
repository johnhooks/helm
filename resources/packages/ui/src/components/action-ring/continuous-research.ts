import type { RingAction } from './action-ring';

// Helm's route and jump clocks provide measured fractions. Search and
// recovery loops have no fixed end, so their marks show the kind of work.
export const continuousReasons: Record<RingAction, string> = {
	transmit:
		'A lilac wave points toward the target. It stops short of the uncharted gap.',
	scan: 'The dot marks elapsed time in this sweep. Even a full circle can end in a miss.',
	jump: 'The bars sweep from the starting angle to the current lock angle. The blue arcs hold that reading between passes.',
	'jump-target':
		'Two arcs turn around the next stop at a steady radius. The ship stays at its departure node.',
	survey: 'A violet arm sweeps every sector as the ship surveys the whole system.',
	resources:
		'Amber ticks resemble mineral spectra. Their narrow sweep signals a focused search.',
	mine: 'The amber search ticks become chevrons that repeat a digging stroke.',
	wrecks: 'Teal dots spread like sonar echoes. They mark the search area and reveal no wreck positions.',
	salvage:
		'The teal search frame closes like a gripper picking up one module at a time.',
};

export const continuousSources: { label: string; url: string }[] = [
	{
		label: 'Transmission · NASA Deep Space Network',
		url: 'https://eyes.nasa.gov/apps/dsn-now/index.html',
	},
	{
		label: 'Sweep · Material Design progress indicators',
		url: 'https://m2.material.io/components/progress-indicators',
	},
	{
		label: 'Phase lock · NASA docking targets',
		url: 'https://ntrs.nasa.gov/api/citations/20170001548/downloads/20170001548.pdf#page=13',
	},
	{
		label: 'Survey · NASA TESS sky sectors',
		url: 'https://science.nasa.gov/missions/tess/nasas-planet-hunting-tess-reveals-dazzling-night-sky/',
	},
	{
		label: 'Resource search · USGS mineral spectroscopy',
		url: 'https://www.usgs.gov/publications/mineral-mapping-and-applications-imaging-spectroscopy',
	},
	{
		label: 'Mining · NASA RASSOR excavator',
		url: 'https://ntrs.nasa.gov/citations/20210011366',
	},
	{
		label: 'Wreck search · NOAA side-scan sonar',
		url: 'https://oceanexplorer.noaa.gov/technology/sonar-side-scan/',
	},
	{
		label: 'Salvage · NASA robotic grapple',
		url: 'https://www.nasa.gov/wp-content/uploads/2023/10/nasa-satellite-servicing-project-report-0511.pdf#page=155',
	},
];
