import Echo from 'laravel-echo';
import Pusher, { type ChannelAuthorizationHandler } from 'pusher-js';
import apiFetch from '@wordpress/api-fetch';

const authorizeChannel: ChannelAuthorizationHandler = async (
	params,
	callback
) => {
	try {
		const auth = await apiFetch<{ auth: string }>({
			path: '/helm/v1/broadcast/auth',
			method: 'POST',
			data: {
				socket_id: params.socketId,
				channel_name: params.channelName,
			},
		});
		callback(null, auth);
	} catch (cause) {
		const error =
			cause instanceof Error
				? cause
				: new Error('Subscription authorization failed', { cause });
		callback(error, null);
	}
};

export function createWebsocketClient(
	settings: NonNullable<HelmSettings['reverb']>
) {
	const client = new Pusher(settings.key, {
		cluster: 'mt1',
		wsHost: settings.host,
		wsPort: settings.port,
		wssPort: settings.port,
		forceTLS: settings.tls,
		enabledTransports: ['ws', 'wss'],
		disableStats: true,
		channelAuthorization: { customHandler: authorizeChannel },
	});
	const echo = new Echo({ broadcaster: 'reverb', key: settings.key, client });
	return { client, echo };
}
