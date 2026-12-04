import { cn } from '@/lib/utils';
import messageRoutes from '@/routes/bookings/messages';
import { useForm, usePoll } from '@inertiajs/react';
import { SendHorizontal } from 'lucide-react';
import { type FormEvent, type KeyboardEvent, useEffect, useRef } from 'react';

export interface BookingMessage {
    id: number;
    body: string;
    sender: string;
    is_mine: boolean;
    sent_at: string;
}

interface BookingChatProps {
    bookingId: string;
    messages: BookingMessage[];
    /** Who the viewer is talking to. */
    otherName: string;
    isClosed: boolean;
    className?: string;
}

const MESSAGES_POLL_INTERVAL_MS = 15_000;

const formatSentAt = (value: string) =>
    new Date(value).toLocaleString('en-NG', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/** Chat between the client and the business about one booking. */
export function BookingChat({ bookingId, messages, otherName, isClosed, className }: BookingChatProps) {
    const form = useForm({ body: '' });
    const listRef = useRef<HTMLOListElement>(null);
    const lastMessageId = messages.at(-1)?.id;

    usePoll(MESSAGES_POLL_INTERVAL_MS, { only: ['messages'] }, { autoStart: !isClosed });

    useEffect(() => {
        listRef.current?.scrollTo({ top: listRef.current.scrollHeight });
    }, [lastMessageId]);

    const send = () => {
        if (!form.data.body.trim() || form.processing) {
            return;
        }

        form.post(messageRoutes.store.url(bookingId), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        send();
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
            event.preventDefault();
            send();
        }
    };

    return (
        <section id="messages" aria-label="Messages" className={cn('flex scroll-mt-24 flex-col gap-4', className)}>
            <div className="flex flex-col gap-0.5">
                <h2 className="text-lg font-bold text-foreground">Messages</h2>
                <p className="text-[13px] text-muted-foreground">Chat with {otherName} about this booking.</p>
            </div>

            {messages.length > 0 ? (
                <ol ref={listRef} aria-live="polite" className="flex max-h-96 flex-col gap-3 overflow-y-auto">
                    {messages.map((message) => (
                        <li key={message.id} className={cn('flex max-w-[85%] flex-col gap-1', message.is_mine ? 'items-end self-end' : 'items-start self-start')}>
                            <span
                                className={cn(
                                    'rounded-2xl px-3.5 py-2.5 text-[15px] leading-snug break-words whitespace-pre-wrap',
                                    message.is_mine ? 'rounded-br-md bg-forest text-white' : 'rounded-bl-md bg-muted text-foreground',
                                )}
                            >
                                {message.body}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {message.sender} · {formatSentAt(message.sent_at)}
                            </span>
                        </li>
                    ))}
                </ol>
            ) : (
                <p className="rounded-2xl bg-muted/60 px-4 py-3.5 text-sm text-muted-foreground">
                    {isClosed ? 'No messages on this booking.' : 'No messages yet. Ask a question or share directions.'}
                </p>
            )}

            {isClosed ? (
                <p className="text-[13px] text-muted-foreground">This booking was cancelled, so the chat is closed.</p>
            ) : (
                <form onSubmit={handleSubmit} className="flex flex-col gap-1.5">
                    <div className="flex items-end gap-2">
                        <label htmlFor="booking-message" className="sr-only">
                            Message {otherName}
                        </label>
                        <textarea
                            id="booking-message"
                            rows={1}
                            maxLength={1000}
                            value={form.data.body}
                            onChange={(event) => form.setData('body', event.target.value)}
                            onKeyDown={handleKeyDown}
                            placeholder="Write a message"
                            className="field-sizing-content max-h-32 min-h-11.5 min-w-0 flex-1 resize-none rounded-2xl border border-border bg-transparent px-3.5 py-2.5 text-[15px] text-foreground outline-none focus-visible:border-forest dark:focus-visible:border-lime"
                        />
                        <button
                            type="submit"
                            aria-label="Send message"
                            disabled={form.processing || !form.data.body.trim()}
                            className="grid size-11.5 shrink-0 place-items-center rounded-full bg-forest text-white disabled:opacity-40 dark:bg-lime dark:text-forest"
                        >
                            <SendHorizontal className="size-4.5" />
                        </button>
                    </div>
                    {form.errors.body && (
                        <p role="alert" className="text-sm text-destructive">
                            {form.errors.body}
                        </p>
                    )}
                </form>
            )}
        </section>
    );
}
