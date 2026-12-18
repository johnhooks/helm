/**
 * Helm Bridge — admin application entry point.
 *
 * Mounts the React app with TanStack Router for client-side navigation.
 * Query-param routing (?path=) keeps everything inside a single WP-Admin page.
 */
import { select } from '@wordpress/data';
import { store as navStore } from '@helm/nav';
import { createRoot } from '@wordpress/element';
import { RouterProvider } from '@tanstack/react-router';
import { router } from './router';
import './fullscreen.css';

const rootElement = document.querySelector('.helm-bridge-root');
if (rootElement) {
	const path = new URLSearchParams(window.location.search).get('path') || '/';
	if (window.helm.settings.shipId && (path === '/' || path === '/timeline')) {
		// Start the same resolver used by the routes while the ship loads.
		select(navStore).getStarNodes();
	}
	createRoot(rootElement).render(<RouterProvider router={router} />);
}
