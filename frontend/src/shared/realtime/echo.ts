import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { http } from '@/shared/api/http'

let echo: Echo<'reverb'> | null = null

/** One WebSocket connection per tab, opened on first use. */
export function getEcho(): Echo<'reverb'> {
  echo ??= createEcho()
  return echo
}

/** Closes the connection, e.g. on logout; the next getEcho() opens a new one. */
export function disconnectEcho(): void {
  echo?.disconnect()
  echo = null
}

function createEcho(): Echo<'reverb'> {
  const secure = window.location.protocol === 'https:'
  const port = Number(window.location.port) || (secure ? 443 : 80)

  return new Echo({
    broadcaster: 'reverb',
    Pusher,
    key: import.meta.env.VITE_REVERB_APP_KEY,
    // Same origin as the SPA: nginx forwards /app/ to Reverb.
    wsHost: window.location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: secure,
    enabledTransports: ['ws', 'wss'],
    // Private channels are authorised through the shared HTTP client, so the bearer token
    // and the refresh-on-401 flow work exactly as for every other API call.
    channelAuthorization: {
      endpoint: '/api/broadcasting/auth',
      transport: 'ajax',
      customHandler: ({ socketId, channelName }, callback) => {
        http
          .post('/broadcasting/auth', { socket_id: socketId, channel_name: channelName })
          .then((response) => callback(null, response.data))
          .catch((error: Error) => callback(error, null))
      },
    },
  })
}
