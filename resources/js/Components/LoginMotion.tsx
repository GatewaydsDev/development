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
import { useTranslation } from 'react-i18next';

const loginMotion: Array<{ icon: LucideIcon; key: string }> = [
    { icon: DoorOpenIcon, key: 'loginMotion.doors' },
    { icon: LockKeyholeIcon, key: 'loginMotion.locks' },
    { icon: RulerIcon, key: 'loginMotion.takeoffs' },
    { icon: BriefcaseIcon, key: 'loginMotion.projects' },
    { icon: MailIcon, key: 'loginMotion.mail' },
    { icon: CalendarDaysIcon, key: 'loginMotion.schedules' },
    { icon: FileSpreadsheetIcon, key: 'loginMotion.bids' },
    { icon: ShieldCheckIcon, key: 'loginMotion.security' },
    { icon: HardHatIcon, key: 'loginMotion.installation' },
    { icon: Building2Icon, key: 'loginMotion.facilities' },
];

export default function LoginMotion() {
    const { t } = useTranslation('auth');

    return (
        <div className="login-motion">
            <p className="sr-only">
                {loginMotion.map((item) => t(item.key)).join(', ')}
            </p>
            <div className="login-motion__ring" aria-hidden="true">
                {loginMotion.map((item, index) => {
                    const Icon = item.icon;

                    return (
                        <div
                            key={item.key}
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
