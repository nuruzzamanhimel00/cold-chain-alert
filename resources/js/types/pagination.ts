export type Paginated<T> = {
    data: T[];
    links: {
        next: string | null;
    };
    meta: {
        current_page: number;
        /** Missing on lists that are not counted, such as readings. */
        last_page?: number;
        total?: number;
    };
};
