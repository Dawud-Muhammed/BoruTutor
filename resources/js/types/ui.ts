export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: import('@/lib/translations').Variants;
};
