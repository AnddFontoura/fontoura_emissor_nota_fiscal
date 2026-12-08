export type Option<T = string> = { value: T; label: string };

export type Tenant = {
    company: {
        id: number;
        name: string;
        cnpj: string;
        environment: 'producao' | 'homologacao';
        driver: string;
    } | null;
    companies: { id: number; name: string }[];
    role: 'owner' | 'admin' | 'operator' | 'viewer' | null;
    can: { manage: boolean; operate: boolean };
    certificateWarning: string | null;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
};
