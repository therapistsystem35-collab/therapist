export interface HealthProps {
    message: string;
}

/** The `_health` template: renders as a page, a mail and a print document. */
export function Health({ message }: HealthProps) {
    return (
        <main data-template="_health">
            <p>{message}</p>
        </main>
    );
}
