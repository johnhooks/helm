import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { dispatch, select } from '@wordpress/data';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { StarNode } from '@helm/types';
import type { NavigationTarget } from '@helm/astrometric';
import { store as actionsStore } from '@helm/actions';
import { store as navStore } from '@helm/nav';
import { AstrometricMenu } from './astrometric-menu';
import { SystemRecordsProvider } from '@helm/shell';

const system = vi.hoisted(() => ({
	data: { survey_complete: false },
	loading: false,
	error: null,
}));
vi.mock('../../../shell/src/hooks/use-system-exploration', () => ({
	useSystemExploration: () => system,
}));

const star: StarNode = {
	id: 1,
	node_id: 42,
	title: 'Sol',
	catalog_id: 'SOL-001',
	spectral_class: 'G2V',
	x: 0,
	y: 0,
	z: 0,
	mass: 1,
	radius: 1,
	node_type: 'star',
};

const starTarget: NavigationTarget = {
	kind: 'star',
	nodeId: star.node_id,
	label: star.title,
	x: star.x,
	y: star.y,
	z: star.z,
	star,
};

const waypointTarget: NavigationTarget = {
	kind: 'waypoint',
	nodeId: 77,
	label: 'Waypoint #77',
	x: 1,
	y: 2,
	z: 3,
};

function seedDirectEdge(fromNodeId: number, targetNodeId: number): void {
	dispatch(navStore).receiveAdjacency(fromNodeId, targetNodeId, true);
}

function seedKnownPath(
	fromNodeId: number,
	targetNodeId: number,
	overrides: Partial<{
		reachable: boolean;
		direct: boolean;
		nodeIds: number[];
		edgeIds: number[];
		totalDistance: number;
		nextNodeId: number | null;
	}> = {}
): void {
	dispatch(navStore).receiveKnownPath(fromNodeId, targetNodeId, {
		reachable: true,
		direct: true,
		nodeIds: [fromNodeId, targetNodeId],
		edgeIds: [101],
		totalDistance: 11.9,
		nextNodeId: targetNodeId,
		...overrides,
	});
}

describe('AstrometricMenu', () => {
	beforeEach(() => {
		system.data.survey_complete = false;
		system.loading = false;
		dispatch(actionsStore).clearDraft();
	});
	it('opens system records from a star without starting a ship action', () => {
		const records = vi.fn(() => <p>Recorded discoveries</p>);
		const onClose = vi.fn();
		function MenuFlow() {
			const [open, setOpen] = useState(true);
			return (
				<SystemRecordsProvider renderRecords={records}>
					{open && (
						<AstrometricMenu
							shipId={88}
							target={starTarget}
							currentNodeId={star.node_id}
							selectedDistance={0}
							hasActiveAction={true}
							onClose={() => {
								onClose();
								setOpen(false);
							}}
						/>
					)}
				</SystemRecordsProvider>
			);
		}
		render(<MenuFlow />);
		fireEvent.click(screen.getByRole('menuitem', { name: /^View system/ }));
		expect(records).toHaveBeenCalledWith(
			star.node_id,
			expect.any(Function),
			undefined
		);
		expect(screen.getByRole('dialog')).toHaveTextContent(
			'Recorded discoveries'
		);
		expect(onClose).toHaveBeenCalledOnce();
		expect(screen.queryByRole('menu')).toBeNull();
		expect(select(actionsStore).getDraft()).toBeNull();
	});
	it('does not offer system records for waypoints', () => {
		render(
			<SystemRecordsProvider renderRecords={() => null}>
				<AstrometricMenu
					shipId={88}
					target={waypointTarget}
					currentNodeId={1}
					selectedDistance={1}
					hasActiveAction={false}
					onClose={vi.fn()}
				/>
			</SystemRecordsProvider>
		);
		expect(
			screen.queryByRole('menuitem', { name: /^View system/ })
		).not.toBeInTheDocument();
	});
	it('drafts a finite system scan only when the ship is at the selected system', () => {
		const onClose = vi.fn();
		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={star.node_id}
				selectedDistance={0}
				hasActiveAction={false}
				onClose={onClose}
			/>
		);
		fireEvent.click(screen.getByRole('menuitem', { name: /^System Scan/ }));
		expect(select(actionsStore).getDraft()).toEqual({
			type: 'survey',
			params: { node_id: star.node_id, focus: 'survey' },
		});
		expect(onClose).toHaveBeenCalledOnce();
		expect(
			screen.queryByRole('menuitem', { name: /^Scan Resources/ })
		).not.toBeInTheDocument();
	});
	it('replaces the completed survey with focused scan drafts', () => {
		system.data.survey_complete = true;
		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={star.node_id}
				selectedDistance={0}
				hasActiveAction={false}
				onClose={vi.fn()}
			/>
		);
		expect(
			screen.queryByRole('menuitem', { name: /^System Scan/ })
		).not.toBeInTheDocument();
		fireEvent.click(
			screen.getByRole('menuitem', { name: /^Scan Resources/ })
		);
		expect(select(actionsStore).getDraft()?.params).toEqual({
			node_id: star.node_id,
			focus: 'resources',
		});
		fireEvent.click(
			screen.getByRole('menuitem', { name: /^Scan Salvage/ })
		);
		expect(select(actionsStore).getDraft()?.params).toEqual({
			node_id: star.node_id,
			focus: 'salvage',
		});
	});
	it('does not offer in-system scans for a remote star', () => {
		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={1}
				selectedDistance={4}
				hasActiveAction={false}
				onClose={vi.fn()}
			/>
		);
		expect(
			screen.queryByRole('menuitem', { name: /^System Scan/ })
		).not.toBeInTheDocument();
	});
	// Tests run sequentially in declaration order; the "no route known" cases
	// are asserted before any seedDirectEdge() call so the module-singleton
	// wp-data registry is still clean at that point.
	it('renders the selected star header and a disabled Jump for the current star', () => {
		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={star.node_id}
				selectedDistance={0}
				hasActiveAction={false}
				onClose={vi.fn()}
			/>
		);

		expect(screen.getByText('Sol')).toBeInTheDocument();
		expect(screen.getByText('G2V')).toBeInTheDocument();
		expect(
			screen.queryByRole('menuitem', { name: /^Scan Route/ })
		).not.toBeInTheDocument();
		const jump = screen.getByRole('menuitem', { name: /^Jump/ });
		expect(jump).toBeDisabled();
		expect(jump).toHaveTextContent('already here');
	});

	it('shows Scan Route and hides Jump when no connected route to this star is known', () => {
		seedKnownPath(1, star.node_id, {
			reachable: false,
			direct: false,
			nodeIds: [],
			edgeIds: [],
			totalDistance: 0,
			nextNodeId: null,
		});
		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={1}
				selectedDistance={11.9}
				hasActiveAction={false}
				onClose={vi.fn()}
			/>
		);

		expect(
			screen.getByRole('menuitem', { name: /^Scan Route/ })
		).toBeInTheDocument();
		expect(
			screen.queryByRole('menuitem', { name: /^Jump/ })
		).not.toBeInTheDocument();
	});

	it('hides Scan Route and enables Jump when a route to this star is already known', () => {
		seedDirectEdge(1, star.node_id);
		seedKnownPath(1, star.node_id);

		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={1}
				selectedDistance={11.9}
				hasActiveAction={false}
				onClose={vi.fn()}
			/>
		);

		expect(
			screen.queryByRole('menuitem', { name: /^Scan Route/ })
		).not.toBeInTheDocument();
		const jump = screen.getByRole('menuitem', { name: /^Jump/ });
		expect(jump).toBeEnabled();
		expect(jump).toHaveTextContent('11.9 ly');
	});

	it('disables Jump with an in-progress detail when another action is active', () => {
		seedKnownPath(1, star.node_id);
		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={1}
				selectedDistance={11.9}
				hasActiveAction={true}
				onClose={vi.fn()}
			/>
		);

		const jump = screen.getByRole('menuitem', { name: /^Jump/ });
		expect(jump).toBeDisabled();
		expect(jump).toHaveTextContent('action in progress');
	});

	it('drafts a jump action and closes the menu when Jump is clicked', () => {
		dispatch(actionsStore).clearDraft();
		seedKnownPath(1, star.node_id);
		const onClose = vi.fn();

		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={1}
				selectedDistance={11.9}
				hasActiveAction={false}
				onClose={onClose}
			/>
		);

		fireEvent.click(screen.getByRole('menuitem', { name: /^Jump/ }));

		const draft = select(actionsStore).getDraft();
		expect(draft).toEqual({
			type: 'jump',
			params: {
				from_node_id: 1,
				target_node_id: star.node_id,
				route: [101],
			},
		});
		expect(onClose).toHaveBeenCalledTimes(1);
	});

	it('keeps Scan Route visible and enables Jump for an indirect known path', () => {
		dispatch(navStore).receiveAdjacency(1, star.node_id, false);
		seedKnownPath(1, star.node_id, {
			direct: false,
			nodeIds: [1, 77, star.node_id],
			edgeIds: [301, 302],
			totalDistance: 14.4,
			nextNodeId: 77,
		});

		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={1}
				selectedDistance={11.9}
				hasActiveAction={false}
				onClose={vi.fn()}
			/>
		);

		expect(
			screen.getByRole('menuitem', { name: /^Scan Route/ })
		).toBeInTheDocument();
		const jump = screen.getByRole('menuitem', { name: /^Jump/ });
		expect(jump).toBeEnabled();
		expect(jump).toHaveTextContent('2 hops · 14.4 ly');
	});

	it('closes on escape', () => {
		const onClose = vi.fn();

		render(
			<AstrometricMenu
				shipId={88}
				target={starTarget}
				currentNodeId={star.node_id}
				selectedDistance={0}
				hasActiveAction={false}
				onClose={onClose}
			/>
		);
		fireEvent.keyDown(document, { key: 'Escape' });

		expect(onClose).toHaveBeenCalledTimes(1);
	});

	it('renders a waypoint header, hides Scan Route, and can draft a waypoint jump', () => {
		dispatch(actionsStore).clearDraft();
		seedDirectEdge(1, waypointTarget.nodeId);
		seedKnownPath(1, waypointTarget.nodeId, {
			edgeIds: [202],
			totalDistance: 4.2,
		});
		const onClose = vi.fn();

		render(
			<AstrometricMenu
				shipId={88}
				target={waypointTarget}
				currentNodeId={1}
				selectedDistance={4.2}
				hasActiveAction={false}
				onClose={onClose}
			/>
		);

		expect(screen.getByText('Waypoint #77')).toBeInTheDocument();
		expect(
			screen.queryByRole('menuitem', { name: /^Scan Route/ })
		).not.toBeInTheDocument();

		fireEvent.click(screen.getByRole('menuitem', { name: /^Jump/ }));

		expect(select(actionsStore).getDraft()).toEqual({
			type: 'jump',
			params: {
				from_node_id: 1,
				target_node_id: waypointTarget.nodeId,
				route: [202],
			},
		});
		expect(onClose).toHaveBeenCalledTimes(1);
	});
});
