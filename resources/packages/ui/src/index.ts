/**
 * Helm UI Component Library
 *
 * @package
 */

export { LCARS_TONES } from './tones';
export type { LcarsTone } from './tones';

export { AppRoot } from './components/app-root';
export type { AppRootProps } from './components/app-root';

export { Button } from './components/button';
export type { ButtonProps } from './components/button';

export { ButtonPanel } from './components/button-panel';
export type { ButtonPanelProps } from './components/button-panel';

export { ArcIndicator } from './components/arc-indicator';
export type { ArcIndicatorProps } from './components/arc-indicator';

export { BarIndicator } from './components/bar-indicator';
export type { BarIndicatorProps } from './components/bar-indicator';

export { MatrixIndicator } from './components/matrix-indicator';
export type { MatrixIndicatorProps } from './components/matrix-indicator';

export { OrbIndicator } from './components/orb-indicator';
export type { OrbIndicatorProps } from './components/orb-indicator';

export { StackIndicator } from './components/stack-indicator';
export type { StackIndicatorProps } from './components/stack-indicator';

export { WarpIndicator } from './components/warp-indicator';
export type { WarpIndicatorProps } from './components/warp-indicator';

export { TitleBar } from './components/title-bar';
export type { TitleBarProps } from './components/title-bar';

export { Title } from './components/title';
export type { TitleProps } from './components/title';

export { Placeholder } from './components/placeholder';
export type { PlaceholderProps } from './components/placeholder';

export { SelectControl } from './components/select-control';
export type {
	SelectControlProps,
	SelectOption,
} from './components/select-control';

export { Toggle } from './components/toggle';
export type { ToggleProps } from './components/toggle';

export { SegmentedControl } from './components/segmented-control';
export type {
	SegmentedControlProps,
	SegmentedOption,
} from './components/segmented-control';

export { StatusBadge } from './components/status-badge';
export type { StatusBadgeProps } from './components/status-badge';

export { Readout } from './components/readout';
export type { ReadoutProps } from './components/readout';

export { SystemGrid, SystemCell } from './components/system-grid';
export type {
	SystemGridProps,
	SystemCellProps,
} from './components/system-grid';

export { Panel } from './components/panel';
export type { PanelProps } from './components/panel';

export { LogCard } from './components/log-card';
export type { LogCardProps } from './components/log-card';

export { ContextMenu } from './components/context-menu';
export { ContextMenuActionItem } from './components/context-menu';
export type {
	ContextMenuProps,
	ContextMenuAction,
	ContextMenuActionItemProps,
} from './components/context-menu';

export { Dropdown } from './components/dropdown';
export type {
	DropdownProps,
	DropdownTriggerProps,
	DropdownPlacement,
} from './components/dropdown';

export { LcarsPanel } from './components/lcars-panel';
export type { LcarsPanelProps } from './components/lcars-panel';

export { LcarsFrame, LcarsHeaderChip } from './components/lcars-frame';
export type {
	LcarsFrameProps,
	LcarsTab,
	LcarsHeaderChipProps,
} from './components/lcars-frame';

export { LcarsModal } from './components/lcars-modal';
export type { LcarsModalProps } from './components/lcars-modal';

export { ProgressBar } from './components/progress-bar';
export type { ProgressBarProps } from './components/progress-bar';

export { CapacityBar } from './components/capacity-bar';
export type {
	CapacityBarProps,
	CapacitySegment,
} from './components/capacity-bar';

export { EquipmentSlot } from './components/equipment-slot';
export type { EquipmentSlotProps } from './components/equipment-slot';

export { Route } from './components/route';
export type {
	RouteLeg,
	RouteNode,
	RouteNodeKind,
	RouteNodeState,
	RouteProps,
	RouteState,
} from './components/route';

export { RouteStepIndicator } from './components/route-step-indicator';
export type { RouteStepIndicatorProps } from './components/route-step-indicator';

export { Tooltip } from './components/tooltip';
export type { TooltipPlacement, TooltipProps } from './components/tooltip';

export { ErrorContent } from './components/error-display';
export type { ErrorContentProps } from './components/error-display';

export { ErrorCompactContent } from './components/error-display';
export type { ErrorCompactContentProps } from './components/error-display';

export { ErrorCard } from './components/error-display';
export type { ErrorCardProps } from './components/error-display';

export { ErrorCompact } from './components/error-display';
export type { ErrorCompactProps } from './components/error-display';

export { ErrorPage } from './components/error-display';
export type { ErrorPageProps } from './components/error-display';

export { ErrorModal } from './components/error-display';
export type { ErrorModalProps } from './components/error-display';

export { Countdown, formatCountdown, formatTime } from './components/countdown';
export type { CountdownProps } from './components/countdown';

export { SideDrawer } from './components/side-drawer';
export type { SideDrawerProps } from './components/side-drawer';

// System Map
export { SystemMap, planetSizeMap } from './components/system-map';
export type { SystemMapProps, GlyphSize } from './components/system-map';

// Glyphs
export { PlanetGlyph, PLANET_TYPES } from './components/glyphs';
export type { PlanetGlyphProps, PlanetType } from './components/glyphs';

export {
	StarGlyph,
	StarArc,
	SPECTRAL_CLASSES,
	STELLAR_TYPES,
} from './components/glyphs';
export type {
	StarGlyphProps,
	StarArcProps,
	SpectralClass,
	StellarType,
} from './components/glyphs';

export { RouteItinerary, RouteSegment } from './components/route-itinerary';
export type {
	RouteItineraryProps,
	RouteItineraryNode,
	RouteItineraryLeg,
	RouteItineraryTarget,
} from './components/route-itinerary';

export { Disclosure } from './components/disclosure';
export type { DisclosureProps } from './components/disclosure';

export { ForecastChart } from './components/forecast-chart';
export type {
	ForecastChartProps,
	ForecastSeries,
} from './components/forecast-chart';

export { HoverPopover } from './components/hover-popover';
export type { HoverPopoverProps } from './components/hover-popover';

export {
	Sparkline,
	type SparklineProps,
} from './components/sparkline/sparkline';
export { ActionRing, ringColors } from './components/action-ring/action-ring';
export type {
	ActionRingProps,
	RingAction,
	ShipRing,
} from './components/action-ring/action-ring';
export {
	GameShell,
	ActivitySummary,
	ShipInstrument,
	ActivityNotice,
} from './components/game-shell/game-shell';
export { SystemGlyph } from './components/system-gauge/system-glyph';
export { SystemGauge } from './components/system-gauge/system-gauge';
export {
	FlightEntry,
	FlightReadings,
	type FlightReadingsProps,
	FlightSummary,
	type FlightEntryProps,
	type FlightSummaryProps,
	type FlightReading,
} from './components/flight-log/flight-log';
export {
	SignalRates,
	EventTracks,
} from './components/signal-tracks/signal-tracks';
