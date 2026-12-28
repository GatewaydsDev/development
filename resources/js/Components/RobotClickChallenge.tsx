import FieldAlert from '@/Components/FieldAlert';
import {
    AppWindowIcon,
    BellIcon,
    Building2Icon,
    CameraIcon,
    ClipboardListIcon,
    DoorOpenIcon,
    FingerprintIcon,
    HammerIcon,
    HardHatIcon,
    KeyRoundIcon,
    LightbulbIcon,
    LockIcon,
    MailIcon,
    PackageIcon,
    PhoneIcon,
    RulerIcon,
    ShieldIcon,
    TruckIcon,
    WarehouseIcon,
    WrenchIcon,
    type LucideIcon,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';

export type RobotChallengeTile = {
    id: string;
    icon: string;
    label: string;
};

export type RobotChallengeData = {
    prompt?: string;
    question?: string;
    token: string;
    tiles?: RobotChallengeTile[];
};

const ICONS: Record<string, { Icon: LucideIcon; color: string }> = {
    door: { Icon: DoorOpenIcon, color: 'text-amber-500' },
    lock: { Icon: LockIcon, color: 'text-cyan-500' },
    key: { Icon: KeyRoundIcon, color: 'text-yellow-400' },
    window: { Icon: AppWindowIcon, color: 'text-sky-500' },
    shield: { Icon: ShieldIcon, color: 'text-emerald-500' },
    wrench: { Icon: WrenchIcon, color: 'text-orange-500' },
    building: { Icon: Building2Icon, color: 'text-indigo-400' },
    camera: { Icon: CameraIcon, color: 'text-violet-400' },
    bell: { Icon: BellIcon, color: 'text-rose-500' },
    hammer: { Icon: HammerIcon, color: 'text-red-500' },
    helmet: { Icon: HardHatIcon, color: 'text-lime-500' },
    truck: { Icon: TruckIcon, color: 'text-blue-500' },
    mail: { Icon: MailIcon, color: 'text-fuchsia-400' },
    ruler: { Icon: RulerIcon, color: 'text-teal-400' },
    phone: { Icon: PhoneIcon, color: 'text-green-500' },
    clipboard: { Icon: ClipboardListIcon, color: 'text-purple-400' },
    light: { Icon: LightbulbIcon, color: 'text-yellow-300' },
    package: { Icon: PackageIcon, color: 'text-pink-400' },
    warehouse: { Icon: WarehouseIcon, color: 'text-blue-300' },
    fingerprint: { Icon: FingerprintIcon, color: 'text-cyan-300' },
};

export default function RobotClickChallenge({
    challenge,
    value,
    error,
    onChange,
}: {
    challenge: RobotChallengeData;
    value: string;
    error?: string;
    onChange: (answer: string) => void;
}) {
    const { t } = useTranslation('auth');
    const selected = value.split(',').map((id) => id.trim()).filter(Boolean);
    const prompt = challenge.prompt || challenge.question || t('robotCheckDefault');

    const toggle = (id: string) => {
        const next = selected.includes(id)
            ? selected.filter((current) => current !== id)
            : [...selected, id];

        onChange(next.sort().join(','));
    };

    return (
        <div className="flex flex-col gap-2">
            <p className="text-sm font-medium text-foreground">{t('robotCheckPrompt', { prompt })}</p>
            <p className="text-xs text-muted-foreground">{t('robotCheckHelp')}</p>
            <div className="grid grid-cols-4 gap-1.5">
                {(challenge.tiles ?? []).map((tile) => {
                    const item = ICONS[tile.icon] ?? ICONS.shield;
                    const Icon = item.Icon;
                    const active = selected.includes(tile.id);

                    return (
                        <button
                            key={tile.id}
                            type="button"
                            onClick={() => toggle(tile.id)}
                            aria-pressed={active}
                            aria-label={tile.label}
                            className={`flex min-h-[4.25rem] flex-col items-center justify-center gap-1 rounded-lg border px-1 py-2 text-[11px] font-medium transition ${
                                active
                                    ? 'border-emerald-600 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200'
                                    : 'border-border bg-background text-foreground hover:bg-muted/50'
                            }`}
                        >
                            <Icon className={`size-6 ${item.color}`} aria-hidden="true" />
                            {tile.label}
                        </button>
                    );
                })}
            </div>
            <FieldAlert title={t('robotCheck')} message={error} />
        </div>
    );
}
