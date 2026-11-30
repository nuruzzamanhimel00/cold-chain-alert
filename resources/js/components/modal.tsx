import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';

type ModalProps = {
    title: string;
    onClose: () => void;
    children: ReactNode;
};

/** A native modal dialog: it traps focus and closes with the Escape key. */
export function Modal({ title, onClose, children }: ModalProps) {
    const dialog = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        dialog.current?.showModal();
    }, []);

    return (
        <dialog
            ref={dialog}
            onClose={onClose}
            className="m-auto w-[calc(100%-2rem)] max-w-md rounded-lg bg-white p-6 text-slate-900 shadow-xl backdrop:bg-slate-900/40"
        >
            <h2 className="mb-4 text-lg font-semibold">{title}</h2>
            {children}
        </dialog>
    );
}
