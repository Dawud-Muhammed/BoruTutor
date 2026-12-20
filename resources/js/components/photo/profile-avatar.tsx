import { usePage } from '@inertiajs/react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

export default function ProfileAvatar({ className }: { className?: string }) {
    const { user } = usePage().props.auth;
    const initials = useInitials();
    if (!user) return null;
    return (
        <Avatar
            aria-hidden="true"
            data-test="profile-avatar"
            key={user.photoRevision}
            className={cn('size-9 text-sm font-semibold', className)}
        >
            {user.photo && <AvatarImage src={user.photo} alt="" />}
            <AvatarFallback className="bg-secondary text-secondary-foreground">
                {initials(user.name)}
            </AvatarFallback>
        </Avatar>
    );
}
