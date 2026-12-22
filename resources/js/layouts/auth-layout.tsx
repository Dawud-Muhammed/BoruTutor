import type { PropsWithChildren } from 'react';
import BookLandscape from '@/components/shared/book-landscape';

export default function AuthLayout({ children }: PropsWithChildren) {
    return (
        <div className="auth-page page-width my-auto grid items-center py-8 sm:py-14 lg:grid-cols-[.88fr_1fr] lg:gap-12 xl:gap-20">
            <div className="mx-auto w-full max-w-[27rem] min-w-0 lg:max-w-[31rem]">
                {children}
            </div>
            <BookLandscape className="hidden w-full lg:block" />
        </div>
    );
}
