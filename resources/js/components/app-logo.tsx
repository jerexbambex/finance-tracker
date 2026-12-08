import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-10 shrink-0 items-center justify-center rounded-full bg-sidebar-primary text-sidebar-primary-foreground shadow-[inset_0_-2px_4px_rgba(0,0,0,0.12)] group-data-[collapsible=icon]:size-8">
                <AppLogoIcon className="size-5 fill-current text-white dark:text-black" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold">Penniepal</span>
                <span className="truncate text-xs text-muted-foreground">
                    Personal finance
                </span>
            </div>
        </>
    );
}
