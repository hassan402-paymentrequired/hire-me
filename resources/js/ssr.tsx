import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import ReactDOMServer from 'react-dom/server';

const appName = import.meta.env.VITE_APP_NAME || 'Proxideck';

createServer((page) =>
    createInertiaApp({
        page,
        render: ReactDOMServer.renderToString,
        title: (title) => (title ? `${title} - ${appName}` : appName),
        resolve: (name) =>
            resolvePageComponent(
                `./pages/${name}.tsx`,
                // The job board is parked until a later release (see routes/web.php).
            import.meta.glob(['./pages/**/*.tsx', '!./pages/*/jobs/**']),
            ),
        setup: ({ App, props }) => {
            return <App {...props} />;  
        },
    }),
);
