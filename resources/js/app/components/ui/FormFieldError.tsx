type FormFieldErrorProps = {
    id?: string;
    message?: string;
};

export function FormFieldError({ id, message }: FormFieldErrorProps) {
    if (!message) {
        return null;
    }

    return (
        <p id={id} className="text-xs text-red-600" role="alert">
            {message}
        </p>
    );
}
