export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

export interface TableFilters {
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
    [key: string]: string | number;
}

export interface DashboardStats {
    gross_sales: number;
    net_sales: number;
    taxes: number;
    tips: number;
    taxes_and_tips: number;
    average_ticket: number;
    total_orders: number;
    total_diners: number;
    inventory_valuation: number;
}

export interface SalesTrendData {
    label: string;
    labels: string[];
    data: number[];
}

export interface StationSalesData {
    labels: string[];
    data: number[];
    colors: string[];
}

export interface TopProductRow {
    id: number;
    name: string;
    category_name: string;
    station: string;
    price: number;
    sold_units: number;
    total_revenue: number;
    available_stock: number;
}

export interface AreaItem {
    id: number;
    name: string;
    sort_order: number;
    is_active: boolean;
    dining_tables_count?: number;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface DiningTableItem {
    id: number;
    area_id: number;
    area_name: string;
    identifier: string;
    status: string;
    position_x: number;
    position_y: number;
    has_active_orders: boolean;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface CustomerItem {
    id: number;
    name: string;
    identification_number: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    orders_count: number;
    invoices_count: number;
    can_delete: boolean;
    created_at?: string | null;
}

export interface CategoryItem {
    id: number;
    name: string;
    station: string;
    icon: string | null;
    color: string | null;
    sort_order: number;
    is_active: boolean;
    products_count?: number;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface ProductItem {
    id: number;
    category_name: string;
    name: string;
    sku: string;
    price: number;
    currency: string;
    price_ves: number;
    price_usd: number;
    price_eur: number;
    tax_rate: number;
    calculated_cost: number;
    gross_profit: number;
    gross_margin: number;
    margin_color: 'success' | 'warning' | 'danger';
    inventory_type: string;
    recipes_count: number;
    station: string;
    unit_of_measure: string;
    current_stock: number;
    available_stock: number;
    minimum_stock: number;
    image_display_url: string | null;
    is_active: boolean;
    allow_notes: boolean;
    is_direct_stock_managed: boolean;
    can_update_stock: boolean;
    can_delete: boolean;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface RecipeItem {
    id: number;
    ingredient_id: number;
    ingredient_name: string;
    ingredient_sku: string;
    ingredient_inventory_type: string;
    quantity: number;
    unit_of_measure: string;
    yield_factor: number;
    unit_cost: number;
    total_cost: number;
}

export interface RecipeCandidate {
    id: number;
    name: string;
    sku: string;
    inventory_type: string;
    unit_of_measure: string;
    unit_cost: number;
    label: string;
}

export interface ProductFormData {
    id: number;
    category_id: number | null;
    name: string;
    sku: string;
    price: number;
    currency: string;
    promotional_price: number | null;
    promo_starts_at: string | null;
    promo_ends_at: string | null;
    cost: number;
    tax_rate: number;
    inventory_type: string;
    station: string;
    available_from: string | null;
    available_to: string | null;
    unit_of_measure: string;
    minimum_stock: number;
    current_stock: number;
    image_display_url: string | null;
    is_active: boolean;
    allow_notes: boolean;
    is_compound: boolean;
    calculated_cost: number;
    gross_profit: number;
    gross_margin: number;
}

export interface RawMaterialItem {
    id: number;
    name: string;
    code: string;
    unit_of_measure: string;
    current_stock: number;
    minimum_stock: number;
    average_cost: number;
    is_active: boolean;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface OrderItemRow {
    id: number;
    code: string;
    table_identifier: string;
    waiter_name: string;
    customer_name: string;
    type: string;
    status: string;
    items_count: number;
    total: number;
    opened_at: string | null;
    closed_at: string | null;
    can_edit: boolean;
}

export interface InvoiceRow {
    id: number;
    invoice_number: string;
    control_number: string;
    order_code: string;
    table_identifier: string;
    customer_name: string;
    customer_identification: string;
    payment_method: string;
    payment_method_label: string;
    exempt_amount: number;
    taxable_base: number;
    subtotal: number;
    tax: number;
    igtf_amount: number;
    tip: number;
    total: number;
    created_at: string | null;
    print_url: string;
}

export interface FiscalDocumentDetail {
    kind: 'invoice';
    document_type?: string;
    id: number;
    document_number: string;
    control_number: string | null;
    emitted_date?: string;
    emitted_time?: string;
    print_count?: number;
    is_original_printed?: boolean;
    created_at: string | null;
    created_at_formatted: string;
    order_code: string;
    table_identifier: string;
    payment_condition?: string;
    emitted_by?: string;
    items_count?: number;
    print_url: string;
    print_copy_url?: string;
    issuer: {
        business_name: string;
        rif: string;
        address: string;
        phone?: string;
        fiscal_machine_serial: string;
        seniat_providence: string;
        emission_mode?: string;
        emission_mode_label?: string;
        is_special_taxpayer?: boolean;
        control_number_range?: string;
        authorized_printer?: {
            name: string;
            rif: string;
            providence: string;
            elaboration_date: string;
        };
    };
    customer: {
        name: string;
        identification: string;
        phone: string;
        address: string;
    };
    amounts: {
        exempt_amount: number;
        taxable_base: number;
        subtotal: number;
        tax: number;
        discount: number;
        tip: number;
        igtf_amount: number;
        total: number;
        grand_total_with_igtf?: number;
    };
    tax_breakdown: {
        exempt_amount: number;
        taxable_base_general: number;
        tax_amount_general: number;
        taxable_base_reduced: number;
        tax_amount_reduced: number;
        taxable_base_additional?: number;
        tax_amount_additional?: number;
        subtotal_without_tax: number;
        total_iva: number;
        total: number;
        igtf_base: number;
        igtf_amount: number;
        usd_rate: number;
        eur_rate: number;
        rate_date?: string;
        total_usd: number;
        total_eur: number;
        total_with_igtf_usd?: number;
        total_with_igtf_eur?: number;
    };
    payment: {
        method: string;
        method_label: string;
        currency: string;
        exchange_rate: number;
        operation_id: string;
        bank?: string | null;
        received_amount: number;
        change_amount: number;
        cash_shift_label: string;
    } | null;
    show_split_payments: boolean;
    split_payments: Array<{
        method: string;
        method_label: string;
        amount: number;
        reference: string;
        bank?: string | null;
        change: number;
    }>;
    items: Array<{
        quantity: number;
        sku: string;
        name: string;
        unit_price: number;
        tax_rate: number;
        tax_code: string;
        tax: number;
        subtotal: number;
    }>;
}

export interface ExchangeRateRow {
    id: number;
    currency: string;
    rate: number;
    source: string;
    fetched_at: string | null;
    created_at: string | null;
}

export interface AdminSettings {
    invoice_print_method: string;
    report_print_method: string;
    issuer_business_name: string;
    issuer_rif: string;
    issuer_address: string;
    issuer_phone: string;
    fiscal_machine_serial: string;
    seniat_providence: string;
    fiscal_emission_mode: string;
    issuer_is_special_taxpayer: boolean;
    control_number_range: string;
    authorized_printer_name: string;
    authorized_printer_rif: string;
    authorized_printer_providence: string;
    authorized_printer_date: string;
    pago_movil_banks: string[];
    card_banks: string[];
    transfer_banks: string[];
}

export interface AdminColumnDef {
    key: string;
    label: string;
    sortable?: boolean;
    align?: 'left' | 'center' | 'right';
    defaultHidden?: boolean;
}
