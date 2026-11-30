type FeedbackProps = {
    notice?: string | null;
    error?: string | null;
};

/** The success and error messages of a page or form. */
export function Feedback({ notice, error }: FeedbackProps) {
    return (
        <>
            {notice && (
                <p role="status" className="mt-4 text-sm text-green-700">
                    {notice}
                </p>
            )}
            {error && (
                <p role="alert" className="mt-4 text-sm text-red-600">
                    {error}
                </p>
            )}
        </>
    );
}
