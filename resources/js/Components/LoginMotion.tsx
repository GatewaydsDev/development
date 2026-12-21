import {
    BriefcaseIcon,
    Building2Icon,
    CalendarDaysIcon,
    DoorOpenIcon,
    FileSpreadsheetIcon,
    HardHatIcon,
    LockKeyholeIcon,
    MailIcon,
    RulerIcon,
    ShieldCheckIcon,
    type LucideIcon,
} from 'lucide-react';

const loginMotion: Array<{ icon: LucideIcon; label: string }> = [
    { icon: DoorOpenIcon, label: 'Doors' },
    { icon: LockKeyholeIcon, label: 'Secure locks' },
    { icon: RulerIcon, label: 'Takeoffs' },
    { icon: BriefcaseIcon, label: 'Projects' },
    { icon: MailIcon, label: 'Mail' },
    { icon: CalendarDaysIcon, label: 'Schedules' },
    { icon: FileSpreadsheetIcon, label: 'Bids' },
    { icon: ShieldCheckIcon, label: 'Security' },
    { icon: HardHatIcon, label: 'Installation' },
    { icon: Building2Icon, label: 'Facilities' },
];

export default function LoginMotion() {
    return (
        <div className="login-motion">
            <p className="sr-only">
                {loginMotion.map((item) => item.label).join(', ')}
            </p>
            <div className="login-motion__ring" aria-hidden="true">
                {loginMotion.map((item, index) => {
                    const Icon = item.icon;

                    return (
                        <div
                            key={item.label}
                            className="login-motion__arm"
                            style={{ ['--login-motion-index' as string]: index }}
                        >
                            <div className="login-motion__pin">
                                <span className="login-motion__badge">
                                    <Icon className="size-5" />
                                </span>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
