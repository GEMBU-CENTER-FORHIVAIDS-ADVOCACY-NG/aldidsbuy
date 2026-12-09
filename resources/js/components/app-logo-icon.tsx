export default function AppLogoIcon({ className }: { className?: string }) {
    return (
        <img
            src="/images/logo.svg"
            alt="AldidsBuy"
            className={className}
            draggable={false}
        />
    );
}
