import { Form, Head, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { show, store } from '@/routes/workflows';

type RequestSummary = {
    id: string;
    status: string;
    preview: string;
    request_revision: number;
    updated_at: string;
};

type Props = {
    workflows: {
        data: RequestSummary[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function Dashboard({ workflows }: Props) {
    return (
        <main className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8 sm:py-12">
            <Head title="Development requests" />

            <h1 className="text-3xl font-semibold tracking-tight">
                Development requests
            </h1>

            <div className="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]">
                <section
                    aria-labelledby="new-request"
                    className="rounded-xl border bg-card p-5 sm:p-6"
                >
                    <h2 id="new-request" className="text-lg font-semibold">
                        New request
                    </h2>
                    <Form {...store.form()} className="mt-5 space-y-4">
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="request">
                                        What would you like to change?
                                    </Label>
                                    <textarea
                                        aria-describedby={
                                            errors.request
                                                ? 'request-error'
                                                : undefined
                                        }
                                        aria-invalid={Boolean(errors.request)}
                                        className="min-h-36 w-full resize-y rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                        id="request"
                                        maxLength={12000}
                                        name="request"
                                        placeholder="Describe the change and any constraints."
                                        required
                                    />
                                    <InputError
                                        id="request-error"
                                        message={errors.request}
                                    />
                                </div>
                                <Button disabled={processing}>
                                    {processing ? 'Saving…' : 'Save request'}
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <section aria-labelledby="saved-requests" className="min-w-0">
                    <h2 id="saved-requests" className="text-lg font-semibold">
                        Saved requests
                    </h2>
                    {workflows.data.length ? (
                        <ul className="mt-4 divide-y rounded-xl border bg-card">
                            {workflows.data.map((workflow) => (
                                <li key={workflow.id}>
                                    <Link
                                        href={show(workflow.id)}
                                        className="flex items-center gap-4 rounded-lg p-4 transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <p className="line-clamp-2 text-sm font-medium wrap-break-word">
                                                {workflow.preview}
                                            </p>
                                            <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                <Badge
                                                    variant="secondary"
                                                    className="capitalize"
                                                >
                                                    {workflow.status}
                                                </Badge>
                                                <span>
                                                    Revision{' '}
                                                    {workflow.request_revision}
                                                </span>
                                                <time
                                                    dateTime={workflow.updated_at.replace(
                                                        ' ',
                                                        'T',
                                                    )}
                                                >
                                                    {workflow.updated_at.slice(
                                                        0,
                                                        10,
                                                    )}
                                                </time>
                                            </div>
                                        </div>
                                        <ArrowRight
                                            aria-hidden="true"
                                            className="size-4 shrink-0 text-muted-foreground"
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-4 rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                            {workflows.current_page === 1
                                ? 'Saved development requests will appear here.'
                                : 'There are no requests on this page.'}
                        </p>
                    )}
                    {(workflows.prev_page_url || workflows.next_page_url) && (
                        <nav
                            aria-label="Request pages"
                            className="mt-4 flex flex-wrap gap-2"
                        >
                            {workflows.prev_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={workflows.prev_page_url}>
                                        Previous page
                                    </Link>
                                </Button>
                            )}
                            {workflows.next_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={workflows.next_page_url}>
                                        Next page
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </main>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
