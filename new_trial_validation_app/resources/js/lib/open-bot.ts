export const OPEN_BOT_EVENT = 'bot:open';

/** Opens the assistant (mounted once in the app layout) from any page, optionally with a first question. */
export function openBot(question?: string) {
    window.dispatchEvent(
        new CustomEvent<string | undefined>(OPEN_BOT_EVENT, {
            detail: question,
        }),
    );
}
