export type Role = 'customer' | 'provider' | 'admin';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role?: Role;
    preferred_locale?: 'en' | 'bn';
}

export interface AreaOption {
    id: number;
    name: string;
    code: string;
}

/** Props shared with every marketplace page (cast from usePage().props). */
export interface SharedProps {
    locale: 'en' | 'bn';
    csrfToken: string;
    availableLocales: Array<'en' | 'bn'>;
    auth: { user: AuthUser | null };
    flash: { success?: string | null; error?: string | null };
    inbox: { unread: number };
    marketplace: {
        currency: string;
        timezone: string;
        areas?: AreaOption[];
    };
    errors: Record<string, string>;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    total: number;
    from: number | null;
    to: number | null;
}

export interface ServiceCard {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    image_url: string | null;
    base_price: string;
    visiting_fee: string;
    estimated_duration_minutes: number;
    category: { id: number; name: string; slug: string } | null;
}

export interface CategoryCard {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    image_url: string | null;
    services_count: number;
}

export interface CategoryShelf {
    id: number;
    name: string;
    slug: string;
    services: ServiceCard[];
}

export interface MarketplaceStats {
    services: number;
    providers: number;
    areas: number;
    completed_orders: number;
}

export interface StatusValue {
    value: string;
    label: string;
}

export interface OrderSummary {
    order_number: string;
    status: StatusValue;
    scheduled_date: string;
    time_slot: string;
    area: string | null;
    customer_name: string | null;
    provider_name: string | null;
    total_amount: string;
    currency: string;
    created_at: string;
}

export interface TimelineEntry {
    from: string | null;
    to: string;
    at: string;
    by: string | null;
    reason: string | null;
}

export interface OrderDetail {
    order_number: string;
    status: StatusValue;
    payment_method: 'cash' | 'sslcommerz';
    scheduled_date: string;
    time_slot: string;
    address: {
        label: string | null;
        address_line: string | null;
        landmark: string | null;
        unit: string | null;
        instructions: string | null;
        area: string | null;
        contact_name: string | null;
        contact_phone: string | null;
    };
    items: {
        service_name: string;
        quantity: number;
        unit_price: string;
        visiting_fee: string;
        line_subtotal: string;
    }[];
    subtotal: string;
    discount_amount: string;
    total_amount: string;
    currency: string;
    coupon_code: string | null;
    customer_notes: string | null;
    cancellation_reason: string | null;
    provider: { id: number; name: string | null; avg_rating: string } | null;
    customer: { name: string | null; email: string | null } | null;
    platform_commission: string | null;
    commission_rate: string | null;
    payment: {
        method: string;
        status: string;
        amount: string;
        currency: string;
        paid_at: string | null;
        confirmed_by: string | null;
        attempts: {
            id: number;
            status: string;
            amount: string;
            currency: string;
            bank_transaction_id: string | null;
            expires_at: string;
        }[];
    } | null;
    review?: {
        rating: number;
        comment: string | null;
    } | null;
    can_review?: boolean;
    placed_at: string;
    timeline: TimelineEntry[];
    abilities: {
        cancel: boolean;
        accept: boolean;
        reject: boolean;
        start: boolean;
        complete: boolean;
        cash_collection_required: boolean;
        pay_online: boolean;
        assign: boolean;
        reassign: boolean;
    };
}

export interface AddressRow {
    id: number;
    label: string;
    service_area_id: number;
    area: string | null;
    serviceable: boolean;
    address_line: string;
    landmark: string | null;
    unit: string | null;
    instructions: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    is_default: boolean;
}

export interface QuoteResult {
    currency: string;
    lines: {
        service_id: number;
        name: string;
        quantity: number;
        unit_price: string;
        visiting_fee: string;
        line_subtotal: string;
    }[];
    subtotal: string;
    discount: string;
    total: string;
    coupon_code: string | null;
}

export interface NotificationRow {
    id: string;
    title: string;
    message: string;
    url: string | null;
    event: string | null;
    read: boolean;
    created_at: string | null;
}
