import { ref } from 'vue';

export type ToastType = 'success' | 'error' | 'warning' | 'info';

export interface ToastMessage {
    id: number;
    type: ToastType;
    message: string;
}

const toasts = ref<ToastMessage[]>([]);
let nextToastId = 1;

export function useToast() {
    const push = (type: ToastType, message: string, durationMs = 4500) => {
        const trimmed = message.trim();
        if (!trimmed) return;

        const id = nextToastId++;
        toasts.value.push({ id, type, message: trimmed });

        if (durationMs > 0 && typeof window !== 'undefined') {
            window.setTimeout(() => {
                dismiss(id);
            }, durationMs);
        }
    };

    const dismiss = (id: number) => {
        toasts.value = toasts.value.filter((t) => t.id !== id);
    };

    return {
        toasts,
        dismiss,
        success: (message: string) => push('success', message),
        error: (message: string) => push('error', message, 6000),
        warning: (message: string) => push('warning', message, 5000),
        info: (message: string) => push('info', message),
    };
}
