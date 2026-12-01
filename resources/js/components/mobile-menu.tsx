import { useEffect, useRef } from 'react';
import { Icon } from '@/components/icon';
import { Sidebar } from '@/components/sidebar';

/**
 * The sidebar as a drawer on small screens. A native modal dialog traps focus
 * and closes with the Escape key.
 */
export function MobileMenu({ onClose }: { onClose: () => void }) {
    const dialog = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        dialog.current?.showModal();

        // An open dialog would keep blocking the page on a wide screen.
        const wide = window.matchMedia('(min-width: 64rem)');
        const closeWhenWide = () => wide.matches && onClose();

        wide.addEventListener('change', closeWhenWide);

        return () => wide.removeEventListener('change', closeWhenWide);
    }, []);

    return (
        <dialog
            ref={dialog}
            aria-label="Menu"
            onClose={onClose}
            // A click on the dialog itself is a click outside the drawer.
            onClick={(e) => e.target === dialog.current && onClose()}
            className="m-0 h-dvh max-h-none w-80 max-w-full bg-transparent p-0 backdrop:bg-slate-900/50"
        >
            <div className="flex h-full">
                <div className="w-64">
                    <Sidebar onNavigate={onClose} />
                </div>
                <button
                    type="button"
                    aria-label="Close menu"
                    onClick={onClose}
                    className="m-3 h-fit cursor-pointer rounded-md bg-slate-900 p-2 text-white"
                >
                    <Icon name="close" />
                </button>
            </div>
        </dialog>
    );
}
