import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

type Props = {
    workflow: {
        status: string;
        version: number;
        request_revision: number;
    };
    revisions: { revision: number; request: string }[];
    events: {
        sequence: number;
        request_revision: number;
        command: string;
        previous_status: string | null;
        status: string;
        actor: string;
        cause: string;
        created_at: string;
    }[];
};

export default function WorkflowDetail({ workflow, revisions, events }: Props) {
    return (
        <main className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8 sm:py-12">
            <Head title="Development request" />
            <Button asChild size="sm" variant="ghost" className="-ml-2">
                <Link href={dashboard()}>
                    <ArrowLeft aria-hidden="true" />
                    All requests
                </Link>
            </Button>

            <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                <h1 className="text-3xl font-semibold tracking-tight">
                    Development request
                </h1>
                <Badge variant="secondary" className="capitalize">
                    {workflow.status}
                </Badge>
            </div>

            <div className="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,0.95fr)]">
                <section aria-labelledby="revisions" className="min-w-0">
                    <h2 id="revisions" className="text-lg font-semibold">
                        Request revisions
                    </h2>
                    <ol className="mt-4 space-y-3">
                        {revisions.map(({ revision, request }) => (
                            <li
                                key={revision}
                                className="rounded-xl border bg-card p-5"
                            >
                                <h3 className="text-sm font-semibold">
                                    Revision {revision}
                                    {revision === workflow.request_revision && (
                                        <span className="ml-2 font-normal text-muted-foreground">
                                            Current
                                        </span>
                                    )}
                                </h3>
                                <p className="mt-3 text-sm/6 wrap-break-word whitespace-pre-wrap">
                                    {request}
                                </p>
                            </li>
                        ))}
                    </ol>
                </section>

                <section aria-labelledby="audit-history" className="min-w-0">
                    <h2 id="audit-history" className="text-lg font-semibold">
                        Audit history
                    </h2>
                    <ol className="mt-4 divide-y rounded-xl border bg-card">
                        {events.map((event) => (
                            <li key={event.sequence} className="p-5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="text-sm font-semibold capitalize">
                                        {event.command === 'create'
                                            ? 'Request saved'
                                            : event.command.replaceAll(
                                                  '_',
                                                  ' ',
                                              )}
                                    </h3>
                                    <Badge variant="outline">
                                        Version {event.sequence}
                                    </Badge>
                                </div>
                                <p className="mt-2 text-sm wrap-break-word">
                                    {event.cause}
                                </p>
                                {event.previous_status !== event.status && (
                                    <p className="mt-1 text-xs text-muted-foreground capitalize">
                                        {event.previous_status &&
                                            `${event.previous_status} → `}
                                        {event.status}
                                    </p>
                                )}
                                <p className="mt-2 text-xs text-muted-foreground">
                                    Revision {event.request_revision}
                                    {' · '}
                                    {event.actor}
                                    {' · '}
                                    <time
                                        dateTime={event.created_at.replace(
                                            ' ',
                                            'T',
                                        )}
                                    >
                                        {event.created_at}
                                    </time>
                                </p>
                            </li>
                        ))}
                    </ol>
                </section>
            </div>
        </main>
    );
}

WorkflowDetail.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
