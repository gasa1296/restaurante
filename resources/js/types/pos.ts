export interface TableItem {
    id: number;
    product_id: number;
    product_name: string;
    quantity: number;
    unit_price: number;
    tax_rate?: number;
    tax?: number;
    subtotal: number;
    station: string;
    kds_status: 'pending' | 'in_preparation' | 'ready' | 'delivered';
    modifiers: Record<string, string | null | undefined> | null;
}

export interface PrintDocument {
    type: 'invoice';
    id: number;
    code: string;
    method: string;
    url: string;
}

export interface ScreenPrebillItem {
    id: number;
    product_id: number;
    sku: string;
    name: string;
    quantity: number;
    unit_price: number;
    subtotal: number;
    tax_rate: number;
    tax_code: string;
    tax: number;
    modifiers: Record<string, string | null | undefined> | null;
}

export interface ScreenPrebillSummary {
    document_type: string;
    is_non_fiscal: true;
    printable: false;
    compliance_reference: string;
    legal_notice: string;
    order_id: number;
    order_code: string;
    table_identifier: string;
    emitted_by: string;
    generated_at: string;
    issuer: {
        business_name: string;
        rif: string;
        address: string;
        phone: string;
        seniat_providence: string;
    };
    customer: {
        name: string;
        identification: string;
        address: string;
        phone: string;
    };
    subtotal: number;
    discount: number;
    tax: number;
    tip: number;
    exempt_amount: number;
    taxable_base: number;
    igtf_amount: number;
    total: number;
    items_count: number;
    items: ScreenPrebillItem[];
    tax_breakdown: {
        exempt_amount: number;
        taxable_base_general: number;
        tax_amount_general: number;
        taxable_base_reduced: number;
        tax_amount_reduced: number;
        taxable_base_total: number;
        subtotal_without_tax: number;
        total_iva: number;
        igtf_referential_base?: number;
        igtf_referential_amount?: number;
    };
    exchange_rates: {
        USD: number;
        EUR: number;
        total_usd: number;
        total_eur: number;
    };
}

export interface ActiveOrder {
    id: number;
    code: string;
    status: string;
    diners_count: number;
    subtotal: number;
    tax: number;
    total: number;
    waiter_name: string;
    customer_id?: number | null;
    customer_name: string | null;
    customer_identification?: string | null;
    customer_address?: string | null;
    customer_phone?: string | null;
    opened_at: string;
    items: TableItem[];
}

export interface DiningTable {
    id: number;
    identifier: string;
    status: string;
    position_x: number;
    position_y: number;
    has_ready_items?: boolean;
    ready_items_count?: number;
    active_order: ActiveOrder | null;
}

export interface Area {
    id: number;
    name: string;
    tables: DiningTable[];
}

export interface Product {
    id: number;
    name: string;
    sku: string;
    price: number;
    currency?: string;
    tax_rate?: number;
    unit_of_measure?: string;
    price_ves?: number;
    price_usd?: number;
    price_eur?: number;
    promotional_price: number | null;
    effective_price: number;
    is_on_promo: boolean;
    available_from: string | null;
    available_to: string | null;
    is_available_now: boolean;
    station: string;
    inventory_type: string;
    available_stock: number;
    allow_notes: boolean;
}

export interface Category {
    id: number;
    name: string;
    station: string;
    color: string | null;
    products: Product[];
}

export interface Customer {
    id: number;
    name: string;
    identification_number: string | null;
    phone: string | null;
    address?: string | null;
}

export interface PaymentMethodMeta {
    key: string;
    label: string;
    requires_reference: boolean;
    is_foreign_currency: boolean;
    affects_local_cash_drawer: boolean;
    currency: string;
}

export interface FiscalIssuerConfig {
    business_name?: string;
    rif?: string;
    address?: string;
    phone?: string;
    fiscal_machine_serial?: string;
    seniat_providence?: string;
    emission_mode?: string;
    is_special_taxpayer?: boolean;
}

export interface PaymentBanksConfig {
    pago_movil: string[];
    card: string[];
    transfer: string[];
}

export interface SplitPaymentLine {
    id: string;
    method: string;
    amount: number;
    foreign_amount?: number;
    received_amount?: number;
    reference: string;
    bank?: string;
}

export interface PosAuthUser {
    id: number;
    name: string;
    role?: string;
    can_prebill?: boolean;
    can_charge?: boolean;
    can_manage_cash?: boolean;
    can_modify_sent_order?: boolean;
    can_access_admin?: boolean;
    can_view_kitchen?: boolean;
    can_view_bar?: boolean;
}

export interface ShiftMethodSummary {
    count: number;
    total: number;
}

export interface ShiftSummary {
    shift_id: number;
    cashier_name: string;
    status: string;
    opened_at: string | null;
    closed_at: string | null;
    initial_amount: number;
    cash_sales: number;
    foreign_cash_ves?: number;
    manual_entries: number;
    manual_exits: number;
    expected_cash: number;
    actual_cash: number | null;
    difference: number | null;
    financials?: {
        total_invoices: number;
        gross_sales: number;
        subtotal_sales: number;
        total_tax: number;
        total_tips: number;
        total_discounts: number;
        by_method: Record<string, ShiftMethodSummary>;
        split_summary?: ShiftMethodSummary;
    };
}

export interface KdsItem {
    id: number;
    name: string;
    quantity: number;
    modifiers: Record<string, string | null | undefined> | null;
    kds_status: 'pending' | 'in_preparation' | 'ready' | 'delivered';
    sent_at: string | null;
}

export interface KdsOrder {
    id: number;
    code: string;
    table: string;
    area: string;
    waiter: string;
    opened_at: string;
    elapsed_minutes: number;
    items: KdsItem[];
}

export interface KdsPermissions {
    can_view_kitchen: boolean;
    can_view_bar: boolean;
    can_view_pos: boolean;
    can_access_admin: boolean;
}

export function extractIncludedTax(
    subtotal: number,
    taxRate: number,
): { taxableBase: number; tax: number } {
    const safeSub = Math.max(0, subtotal);
    if (safeSub <= 0 || taxRate <= 0) {
        return { taxableBase: 0, tax: 0 };
    }
    const taxableBase = Math.round((safeSub / (1 + taxRate / 100)) * 100) / 100;
    const tax = Math.round((safeSub - taxableBase) * 100) / 100;
    return { taxableBase, tax };
}

export function getCsrfToken(): string {
    const meta = document.querySelector(
        'meta[name="csrf-token"]',
    ) as HTMLMetaElement | null;
    if (meta?.content) return meta.content;

    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}
