import ApplicationLogo from '@/Components/ApplicationLogo';
import UserAvatar from '@/Components/UserAvatar';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { UnreadMailHover } from '@/Components/UnreadMailButton';
import { unreadInboxHref } from '@/lib/unreadInbox';
import { useUnreadMail } from '@/lib/unreadMail';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import LogoutConfirmDialog from '@/Components/LogoutConfirmDialog';
import { useEffect, useRef, useState } from 'react';
import {
    ActivityIcon,
    BookUserIcon,
    BoxesIcon,
    BriefcaseIcon,
    Building2Icon,
    CalendarRangeIcon,
    ChevronDownIcon,
    ChevronsDownUpIcon,
    ChevronsUpDownIcon,
    CircleUserIcon,
    FileCodeIcon,
    FilesIcon,
    FileScanIcon,
    FileSearchIcon,
    FileSignatureIcon,
    CalendarClockIcon,
    FlagIcon,
    FolderKanbanIcon,
    LayoutGridIcon,
    MailIcon,
    PlugIcon,
    SettingsIcon,
    SparklesIcon,
    CalendarDaysIcon,
    UserRoundCogIcon,
    ClipboardListIcon,
    CreditCardIcon,
    DatabaseIcon,
    ClockIcon,
    FileSpreadsheetIcon,
    RulerIcon,
    HardHatIcon,
    MegaphoneIcon,
    PenLineIcon,
    IdCardIcon,
    ArchiveIcon,
    InboxIcon,
    LandmarkIcon,
    LayoutDashboardIcon,
    KeyRoundIcon,
    LayersIcon,
    LockKeyholeIcon,
    LogOutIcon,
    SendIcon,
    SquarePenIcon,
    MessageSquareIcon,
    PackageIcon,
    PaletteIcon,
    PanelLeftCloseIcon,
    ChartLineIcon,
    ClipboardCheckIcon,
    GaugeIcon,
    ReceiptIcon,
    PanelLeftOpenIcon,
    GraduationCapIcon,
    ShieldCheckIcon,
    SunIcon,
    UserCogIcon,
    UserPlusIcon,
    UsersIcon,
    WrenchIcon,
    type LucideIcon,
} from 'lucide-react';


type NavItem = {
    title: string;
    href?: string;
    icon: LucideIcon;
    active?: boolean;
    badge?: string | number;
    badgeVariant?: 'default' | 'secondary' | 'outline' | 'destructive';
    alert?: boolean;
    mailPreview?: boolean;
    children?: NavItem[];
};

type NavGroup = {
    label: string;
    icon: LucideIcon;
    items: NavItem[];
    plain?: boolean;
};

function SidebarLabel({
    collapsed,
    className,
    children,
}: {
    collapsed: boolean;
    className?: string;
    children: string;
}) {
    return (
        <span
            className={cn(
                'inline-block overflow-hidden text-ellipsis whitespace-nowrap align-middle transition-[max-width,opacity,margin] duration-500 ease-in-out motion-reduce:transition-none',
                collapsed ? 'ml-0 max-w-0 opacity-0' : 'max-w-56 opacity-100',
                className,
            )}
        >
            {children}
        </span>
    );
}

function SidebarNavLink({
    item,
    collapsed,
    unreadMail,
    onNavigate,
}: {
    item: NavItem;
    collapsed: boolean;
    unreadMail: number;
    onNavigate?: () => void;
}) {
    if (!item.href) {
        return null;
    }

    const Icon = item.icon;
    const isActive = item.active;
    const link = (
        <div
            className={cn(
                'group flex min-h-11 w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors lg:min-h-0',
                isActive
                    ? 'dash-accent shadow-sm'
                    : 'text-muted-foreground hover:bg-white/70 hover:text-foreground dark:hover:bg-white/10',
            )}
        >
            <Link
                href={item.href}
                aria-current={isActive ? 'page' : undefined}
                onClick={onNavigate}
                title={collapsed && !(item.mailPreview && unreadMail > 0) ? item.title : undefined}
                className={cn(
                    'flex min-w-0 flex-1 items-center transition-[gap] duration-500 ease-in-out motion-reduce:transition-none',
                    collapsed ? 'gap-0' : 'gap-2.5',
                )}
            >
                <Icon
                    className={cn(
                        'size-4 shrink-0 transition',
                        item.alert && 'animate-mail-alert text-red-600 dark:text-red-400',
                        isActive
                            ? 'text-white'
                            : !item.alert && 'text-muted-foreground group-hover:text-foreground',
                    )}
                />
                <SidebarLabel collapsed={collapsed}>{item.title}</SidebarLabel>
            </Link>
            {!collapsed && item.badge && (
                item.mailPreview ? (
                    <Link
                        href={unreadInboxHref()}
                        aria-label={`${item.badge} unread ${item.badge === 1 ? 'email' : 'emails'}`}
                        onClick={onNavigate}
                        className="ml-auto"
                    >
                        <Badge
                            variant={isActive ? 'secondary' : item.badgeVariant ?? 'outline'}
                            className="text-[10px]"
                        >
                            {item.badge}
                        </Badge>
                    </Link>
                ) : (
                    <Badge
                        variant={isActive ? 'secondary' : item.badgeVariant ?? 'outline'}
                        className="ml-auto text-[10px]"
                    >
                        {item.badge}
                    </Badge>
                )
            )}
        </div>
    );

    if (!item.mailPreview) {
        return link;
    }

    return (
        <UnreadMailHover placement="end" className="block w-full">
            {link}
        </UnreadMailHover>
    );
}

const openGroupsKey = 'gateway-sidebar-open-groups';

function readSavedOpenGroups(): string[] {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const saved = window.localStorage.getItem(openGroupsKey);
        const parsed = saved ? JSON.parse(saved) : [];

        return Array.isArray(parsed) ? parsed.filter((label) => typeof label === 'string') : [];
    } catch {
        return [];
    }
}

function writeSavedOpenGroups(groups: string[]) {
    try {
        window.localStorage.setItem(openGroupsKey, JSON.stringify(groups));
    } catch {
        // The menu still opens and closes for this page view.
    }
}

const formatLastLogin = (value?: string | null) => {
    if (!value) {
        return 'Never';
    }

    try {
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return new Intl.DateTimeFormat(undefined, {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(date);
    } catch {
        return value;
    }
};

export default function DashboardSidebar({
    className,
    onNavigate,
    onToggleCollapse,
    collapsed = false,
}: {
    className?: string;
    onNavigate?: () => void;
    onToggleCollapse?: () => void;
    collapsed?: boolean;
}) {
    const page = usePage<PageProps>();
    const { auth } = page.props;
    const unreadMail = useUnreadMail();
    const systemUpdatesUnread = usePage<PageProps>().props.auth.systemUpdatesUnread ?? 0;
    const navRef = useRef<HTMLElement>(null);
    const [confirmLogout, setConfirmLogout] = useState(false);
    const [openMenus, setOpenMenus] = useState<string[]>(() =>
        page.url.includes('/addendum-readings') || page.url.includes('/drawing-scans')
            ? ['Document Scanner']
            : [],
    );
    const clientManagerNav = Boolean(page.props.auth.clientManagerNav);
    const companyMaster = Boolean(page.props.auth.companyMaster);
    const [openGroups, setOpenGroups] = useState<string[]>(
        clientManagerNav ? ['Overview', 'Projects', 'Team', 'Account'] : ['Overview'],
    );
    const user = auth.user;
    const can = auth.can ?? {};


    const canViewProjects = Boolean(can.viewProjects);
    const canViewBids = Boolean(can.viewBids);
    const canViewGovernment = Boolean(can.viewGovernmentOpportunities);
    const canViewQuotations = Boolean(can.viewQuotations);
    const canViewContactsDirectory = Boolean(can.viewContactsDirectory);
    const canViewTakeoffs = Boolean(can.viewTakeoffs);
    const canViewProducts = Boolean(can.viewProducts);
    const canViewServices = Boolean(can.viewServices);
    const canViewContractors = Boolean(can.viewContractors);
    const canViewEmployees = Boolean(can.viewEmployees);
    const canViewMySchedule = Boolean(can.viewMySchedule);
    const canViewClientPortal = Boolean(can.viewClientPortal);
    const canManageClientTeam = Boolean(can.manageClientTeam);
    const canViewDashboard = Boolean(can.viewDashboard);
    const isClientOnly = canViewClientPortal && !canViewDashboard;
    const canViewUsers = Boolean(can.viewUsers);
    const canManageMicrosoft365 = Boolean(can.manageMicrosoft365);
    const canManageAccess = Boolean(can.manageAccess);
    const canManageUserLevels = Boolean(can.manageUserLevels);
    const canViewUserActivity = Boolean(can.viewUserActivity);
    const canManageExpenses = Boolean(can.manageExpenses);
    const canManageDatabase = Boolean(can.manageDatabase);
    const canManageProjectControl = Boolean(can.manageProjectControl);
    const canOpenDailyTasks = Boolean(can.openDailyTasks);
    const canViewOshaSections = Boolean(can.viewOshaSections);
    const canViewSecurityManual = Boolean(can.viewSecurityManual);
    const canViewJobProgress = Boolean(can.viewJobProgress);
    const canViewWorkSchedule =
        canViewEmployees && Boolean(can.viewWorkSchedule);
    const canViewAttendance = canViewEmployees && Boolean(can.viewAttendance);
    const dailyTasksPending = Number(page.props.dailyTasksPending ?? 0);
    const canCorrectRecords = Boolean(can.correctRecords);
    const canViewCompany = Boolean(can.viewCompany);
    const canManageDocumentColors = Boolean(can.manageDocumentColors);

    const isRouteActive = (patterns: string | string[]) => {
        if (Array.isArray(patterns)) {
            return patterns.some((pattern) => Boolean(route().current(pattern)));
        }

        return Boolean(route().current(patterns));
    };

    const mailboxQuery = new URLSearchParams(page.url.split('?')[1] ?? '');
    const mailboxFolder = mailboxQuery.get('folder') === 'sent' || mailboxQuery.get('folder') === 'archive'
        ? mailboxQuery.get('folder')
        : 'inbox';
    const composingMail = mailboxQuery.get('compose') === '1';
    const onMailbox = isRouteActive('mailbox.*');

    const staffGroups: NavGroup[] = [
        {
            label: 'Overview',
            icon: LayoutGridIcon,
            items: [
                ...(canViewClientPortal
                    ? [
                          {
                              title: 'My projects',
                              href: route('portal.index'),
                              icon: BriefcaseIcon,
                              active: isRouteActive(['portal.index', 'portal.projects.*', 'portal.photos.*', 'portal.quality-reports.*']),
                          },
                      ]
                    : []),
                ...(canManageClientTeam
                    ? [
                          {
                              title: 'Company team',
                              href: route('portal.team.index'),
                              icon: UsersIcon,
                              active: isRouteActive('portal.team.*'),
                          },
                      ]
                    : []),
                ...(canViewDashboard
                    ? [
                          {
                              title: 'Dashboard',
                              href: route('dashboard'),
                              icon: LayoutDashboardIcon,
                              active: isRouteActive('dashboard'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Email',
            icon: MailIcon,
            items: [
                ...(!isClientOnly && Boolean(can.viewMailbox)
                    ? [
                          {
                              title: 'Inbox',
                              href: unreadMail > 0
                                  ? unreadInboxHref()
                                  : route('mailbox.index', { folder: 'inbox' }),
                              icon: InboxIcon,
                              active: onMailbox && !composingMail && mailboxFolder === 'inbox',
                              alert: unreadMail > 0,
                              badge: unreadMail > 0 ? unreadMail : undefined,
                              badgeVariant: 'destructive' as const,
                              mailPreview: true,
                          },
                          {
                              title: 'Sent',
                              href: route('mailbox.index', { folder: 'sent' }),
                              icon: SendIcon,
                              active: onMailbox && !composingMail && mailboxFolder === 'sent',
                          },
                          {
                              title: 'Archive',
                              href: route('mailbox.index', { folder: 'archive' }),
                              icon: ArchiveIcon,
                              active: onMailbox && !composingMail && mailboxFolder === 'archive',
                          },
                          {
                              title: 'Compose',
                              href: route('mailbox.index', { compose: 1 }),
                              icon: SquarePenIcon,
                              active: onMailbox && composingMail,
                          },
                      ]
                    : []),
                ...(Boolean(can.manageEmailTemplates)
                    ? [
                          {
                              title: 'Email templates',
                              href: route('contact-directory.email-templates.index'),
                              icon: FileCodeIcon,
                              active: isRouteActive('contact-directory.email-templates.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Work',
            icon: FolderKanbanIcon,
            items: [
                ...(Boolean(can.viewLeads)
                    ? [
                          {
                              title: 'Leads',
                              href: route('admin.leads.index'),
                              icon: UserPlusIcon,
                              active: isRouteActive('admin.leads.*'),
                          },
                      ]
                    : []),
                ...(canViewProjects
                    ? [
                          {
                              title: 'Projects',
                              href: route('admin.projects.index'),
                              icon: BriefcaseIcon,
                              active: isRouteActive('admin.projects.*'),
                          },
                      ]
                    : []),
                ...(Boolean(can.viewDocumentScanner)
                    ? [
                          {
                              title: 'Document Scanner',
                              icon: FilesIcon,
                              active:
                                  isRouteActive('admin.addendum-readings.*')
                                  || isRouteActive('admin.drawing-scans.*'),
                              children: [
                                  {
                                      title: 'Drawing Scanner',
                                      href: route('admin.drawing-scans.index'),
                                      icon: FileScanIcon,
                                      active: isRouteActive('admin.drawing-scans.*'),
                                  },
                                  {
                                      title: 'Addendum Scanner',
                                      href: route('admin.addendum-readings.index'),
                                      icon: FileSearchIcon,
                                      active: isRouteActive('admin.addendum-readings.*'),
                                  },
                              ],
                          },
                      ]
                    : []),
                ...(canViewTakeoffs
                    ? [
                          {
                              title: 'Takeoffs',
                              href: route('admin.takeoffs.index'),
                              icon: RulerIcon,
                              active: isRouteActive('admin.takeoffs.*'),
                          },
                      ]
                    : []),
                ...(Boolean(can.viewTakeoffPricing)
                    ? [
                          {
                              title: 'Supplier quotations',
                              href: route('admin.supplier-quotations.index'),
                              icon: ReceiptIcon,
                              active: isRouteActive('admin.supplier-quotations.*'),
                          },
                      ]
                    : []),
                ...(canViewQuotations
                    ? [
                          {
                              title: 'Quotations',
                              href: route('admin.quotations.index'),
                              icon: FileSpreadsheetIcon,
                              active: isRouteActive('admin.quotations.*'),
                          },
                      ]
                    : []),
                ...(canViewBids
                    ? [
                          {
                              title: 'Bids',
                              href: route('admin.bids.index'),
                              icon: ClipboardListIcon,
                              active: isRouteActive('admin.bids.*'),
                          },
                      ]
                    : []),
                ...(Boolean(can.viewContractSignings)
                    ? [
                          {
                              title: 'Contract signing',
                              href: route('admin.contract-signings.index'),
                              icon: SendIcon,
                              active: isRouteActive('admin.contract-signings.*'),
                          },
                      ]
                    : []),
                ...(Boolean(can.viewContracts)
                    ? [
                          {
                              title: 'Contracts',
                              href: route('admin.contracts.index'),
                              icon: FileSignatureIcon,
                              active: isRouteActive('admin.contracts.*'),
                          },
                      ]
                    : []),
                ...(canManageProjectControl
                    ? [
                          {
                              title: 'Project control',
                              href: route('admin.project-control.index'),
                              icon: ChartLineIcon,
                              active: isRouteActive('admin.project-control.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Government',
            icon: FlagIcon,
            items: [
                ...(canViewGovernment
                    ? [
                          {
                              title: 'Opportunities',
                              href: route('admin.sam-gov.opportunities.index'),
                              icon: LandmarkIcon,
                              active: isRouteActive('admin.sam-gov.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Field operations',
            icon: CalendarRangeIcon,
            items: [
                ...(canViewWorkSchedule
                    ? [
                          {
                              title: 'Work Schedule',
                              href: route('admin.employee-schedules.index'),
                              icon: CalendarClockIcon,
                              active: isRouteActive(
                                  'admin.employee-schedules.*',
                              ),
                          },
                      ]
                    : []),
                ...(canViewJobProgress
                    ? [
                          {
                              title: 'Job progress',
                              href: route('admin.job-progress.index'),
                              icon: GaugeIcon,
                              active: isRouteActive('admin.job-progress.*'),
                          },
                      ]
                    : []),
                ...(canViewSecurityManual
                    ? [
                          {
                              title: 'Security manual',
                              href: route('admin.security-manuals.index'),
                              icon: ShieldCheckIcon,
                              active: isRouteActive('admin.security-manuals.*'),
                          },
                          {
                              title: 'Security quiz',
                              href: route('admin.security-quiz.index'),
                              icon: GraduationCapIcon,
                              active: isRouteActive('admin.security-quiz.*'),
                          },
                      ]
                    : []),
                ...(canViewOshaSections
                    ? [
                          {
                              title: 'OSHA meetings',
                              href: route('admin.osha-sections.index'),
                              icon: MegaphoneIcon,
                              active: isRouteActive('admin.osha-sections.*'),
                          },
                          {
                              title: 'Daily OSHA meetings',
                              href: route('admin.osha-meetings.index'),
                              icon: PenLineIcon,
                              active: isRouteActive('admin.osha-meetings.*'),
                          },
                      ]
                    : []),
                ...(canOpenDailyTasks
                    ? [
                          {
                              title: 'Daily tasks',
                              href: route('admin.daily-tasks.index'),
                              icon: ClipboardCheckIcon,
                              active: isRouteActive('admin.daily-tasks.*'),
                              alert: dailyTasksPending > 0,
                              badge:
                                  dailyTasksPending > 0
                                      ? dailyTasksPending
                                      : undefined,
                              badgeVariant: 'destructive' as const,
                          },
                      ]
                    : []),
                ...(canViewAttendance
                    ? [
                          {
                              title: 'Attendance',
                              href: route('admin.employee-attendance.index'),
                              icon: CalendarDaysIcon,
                              active: isRouteActive(
                                  'admin.employee-attendance.*',
                              ),
                          },
                      ]
                    : []),
                ...(canViewMySchedule && !canViewWorkSchedule
                    ? [
                          {
                              title: 'My schedule',
                              href: route('admin.my-schedule.index'),
                              icon: CalendarClockIcon,
                              active: isRouteActive('admin.my-schedule.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Company',
            icon: Building2Icon,
            items: canViewContactsDirectory
                ? [
                      {
                          title: 'Companies',
                          href: route('contact-directory.companies.index'),
                          icon: Building2Icon,
                          active: isRouteActive(
                              'contact-directory.companies.*',
                          ),
                      },
                  ]
                : [],
        },
        {
            label: 'Contacts & follow-ups',
            icon: BookUserIcon,
            items: [
                ...(canViewContactsDirectory
                    ? [
                          {
                              title: 'My Day',
                              href: route('contact-directory.my-day.index'),
                              icon: SunIcon,
                              active: isRouteActive('contact-directory.my-day.*'),
                          },
                          {
                              title: 'Inquiries',
                              href: route('contact-directory.inquiries.index'),
                              icon: MessageSquareIcon,
                              active: isRouteActive(
                                  'contact-directory.inquiries.*',
                              ),
                          },
                          {
                              title: 'Follow-ups',
                              href: route('contact-directory.follow-ups.index'),
                              icon: CalendarClockIcon,
                              active: isRouteActive(
                                  'contact-directory.follow-ups.*',
                              ),
                          },
                          {
                              title: 'Price requests',
                              href: route(
                                  'contact-directory.price-requests.index',
                              ),
                              icon: FileSpreadsheetIcon,
                              active: isRouteActive(
                                  'contact-directory.price-requests.*',
                              ),
                          },
                          {
                              title: 'Directory contacts',
                              href: route('contact-directory.contacts.index'),
                              icon: IdCardIcon,
                              active: isRouteActive(
                                  'contact-directory.contacts.*',
                              ),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Catalog',
            icon: BoxesIcon,
            items: [
                ...(canViewProducts
                    ? [
                          {
                              title: 'Products',
                              href: route('admin.products.index'),
                              icon: PackageIcon,
                              active: isRouteActive('admin.products.*'),
                          },
                      ]
                    : []),
                ...(canViewServices
                    ? [
                          {
                              title: 'Services',
                              href: route('admin.services.index'),
                              icon: WrenchIcon,
                              active: isRouteActive('admin.services.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'People & team',
            icon: UsersIcon,
            items: [
                ...(canViewContractors
                    ? [
                          {
                              title: 'Contractors',
                              href: route('admin.contractors.index'),
                              icon: HardHatIcon,
                              active: isRouteActive('admin.contractors.*'),
                          },
                      ]
                    : []),
                ...(canViewEmployees
                    ? [
                          {
                              title: 'Employees',
                              href: route('admin.employees.index'),
                              icon: UsersIcon,
                              active: isRouteActive('admin.employees.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Users',
            icon: UserRoundCogIcon,
            items: [
                ...(canViewUsers
                    ? [
                          {
                              title: 'User Management',
                              href: route('admin.users.index'),
                              icon: UserCogIcon,
                              active: isRouteActive('admin.users.*'),
                          },
                      ]
                    : []),
                ...(canManageMicrosoft365
                    ? [
                          {
                              title: 'Microsoft 365 accounts',
                              href: route('admin.microsoft-accounts.index'),
                              icon: PlugIcon,
                              active: isRouteActive('admin.microsoft-accounts.*'),
                          },
                      ]
                    : []),
                ...(Boolean(can.manageUserDefaults)
                    ? [
                          {
                              title: 'User Defaults',
                              href: route('admin.user-defaults.edit'),
                              icon: KeyRoundIcon,
                              active: isRouteActive('admin.user-defaults.*'),
                          },
                      ]
                    : []),
                ...(canManageAccess
                    ? [
                          {
                              title: 'Access Control',
                              href: route('admin.access-control.index'),
                              icon: LockKeyholeIcon,
                              active: isRouteActive('admin.access-control.*'),
                          },
                      ]
                    : []),
                ...(canManageUserLevels
                    ? [
                          {
                              title: 'User Levels',
                              href: route('admin.user-levels.index'),
                              icon: LayersIcon,
                              active: isRouteActive('admin.user-levels.*'),
                          },
                      ]
                    : []),
                ...(canViewUserActivity
                    ? [
                          {
                              title: 'Activity Audit',
                              href: route('admin.user-activities.index'),
                              icon: ActivityIcon,
                              active: isRouteActive('admin.user-activities.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Expenses',
            icon: ReceiptIcon,
            items: [
                ...(canManageExpenses
                    ? [
                          {
                              title: 'Expenses',
                              href: route('admin.expenses.index'),
                              icon: ReceiptIcon,
                              active: isRouteActive('admin.expenses.*'),
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Administration',
            icon: SettingsIcon,
            items: [
                ...(canManageDatabase
                    ? [
                          {
                              title: 'Database',
                              href: route('admin.database.edit'),
                              icon: DatabaseIcon,
                              active: isRouteActive('admin.database.*'),
                          },
                      ]
                    : []),
                ...(canManageDocumentColors
                    ? [
                          {
                              title: 'Print layouts',
                              href: route('admin.document-settings.edit'),
                              icon: PaletteIcon,
                              active: isRouteActive(
                                  'admin.document-settings.*',
                              ),
                          },
                      ]
                    : []),
                ...(canCorrectRecords
                    ? [
                          {
                              title: 'Record corrections',
                              href: route('admin.record-corrections.index'),
                              icon: ShieldCheckIcon,
                              active: isRouteActive(
                                  'admin.record-corrections.*',
                              ),
                          },
                      ]
                    : []),
                ...(can.viewSystemUpdates
                    ? [
                          {
                              title: 'System updates',
                              href: route('admin.system-updates.index'),
                              icon: SparklesIcon,
                              active: isRouteActive('admin.system-updates.*'),
                              alert: systemUpdatesUnread > 0,
                              badge:
                                  systemUpdatesUnread > 0
                                      ? systemUpdatesUnread
                                      : undefined,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Account',
            icon: CircleUserIcon,
            items: [
                {
                    title: 'Account & Profile',
                    href: route('profile.edit'),
                    icon: UserCogIcon,
                    active: isRouteActive('profile.*'),
                },
                ...(canViewCompany
                    ? [
                          {
                              title: 'Company Settings',
                              href: route('admin.company.show'),
                              icon: Building2Icon,
                              active: isRouteActive('admin.company.*'),
                          },
                      ]
                    : []),
                {
                    title: 'Themes',
                    href: route('appearance.edit'),
                    icon: PaletteIcon,
                    active: isRouteActive('appearance.edit'),
                },
            ],
        },
    ].filter((group) => group.items.length > 0);
    const portalProjectRoutes = ['portal.projects.*', 'portal.photos.*', 'portal.quality-reports.*'];
    const navigationGroups: NavGroup[] = clientManagerNav
        ? [
              {
                  label: 'Overview',
                  icon: LayoutGridIcon,
                  items: [
                      {
                          title: 'Dashboard',
                          href: canViewDashboard ? route('dashboard') : route('portal.index'),
                          icon: LayoutDashboardIcon,
                          active: canViewDashboard ? isRouteActive('dashboard') : isRouteActive('portal.index'),
                      },
                  ],
              },
              ...(canViewClientPortal
                  ? [
                        {
                            label: 'Projects',
                            icon: BriefcaseIcon,
                            items: [
                                {
                                    title: 'My projects',
                                    href: route('portal.index'),
                                    icon: BriefcaseIcon,
                                    active: canViewDashboard
                                        ? isRouteActive(['portal.index', ...portalProjectRoutes])
                                        : isRouteActive(portalProjectRoutes),
                                },
                            ],
                        },
                    ]
                  : []),
              ...(canManageClientTeam
                  ? [
                        {
                            label: 'Team',
                            icon: UsersIcon,
                            items: [
                                {
                                    title: 'Company team',
                                    href: route('portal.team.index'),
                                    icon: UsersIcon,
                                    active: isRouteActive('portal.team.*'),
                                },
                            ],
                        },
                    ]
                  : []),
              {
                  label: 'Account',
                  icon: CircleUserIcon,
                  items: [
                      {
                          title: 'Account & Profile',
                          href: route('profile.edit'),
                          icon: UserCogIcon,
                          active: isRouteActive('profile.*'),
                      },
                      {
                          title: 'Payments',
                          href: route('portal.payments.show'),
                          icon: CreditCardIcon,
                          active: isRouteActive('portal.payments.*'),
                      },
                      {
                          title: 'Themes',
                          href: route('appearance.edit'),
                          icon: PaletteIcon,
                          active: isRouteActive('appearance.edit'),
                      },
                  ],
              },
              ...staffGroups.filter((group) => group.label !== 'Overview' && group.label !== 'Account' && !(companyMaster && group.label === 'Email')),
          ].filter((group) => group.items.length > 0)
        : staffGroups;

    useEffect(() => {
        if (clientManagerNav) {
            setOpenGroups(navigationGroups.map((group) => group.label));

            return;
        }

        const saved = readSavedOpenGroups();
        const active = navigationGroups.find((group) => group.items.some((item) => item.active));

        setOpenGroups([active?.label ?? saved[0] ?? 'Overview']);
    }, []);

    const toggleGroup = (label: string) => {
        setOpenGroups((current) => {
            const onlyThisOne = current.length === 1 && current[0] === label;
            const next = onlyThisOne ? [] : [label];

            writeSavedOpenGroups(next);

            return next;
        });
    };

    const activeGroup = navigationGroups.find((group) => group.items.some((item) => item.active));
    const allGroupsOpen = navigationGroups.every((group) => openGroups.includes(group.label));

    const toggleAllGroups = () => {
        const next = allGroupsOpen
            ? [activeGroup?.label ?? openGroups[0]].filter((label): label is string => Boolean(label))
            : navigationGroups.map((group) => group.label);

        setOpenGroups(next);
        writeSavedOpenGroups(next);
    };

    useEffect(() => {
        const titles = navigationGroups.flatMap((group) =>
            group.items
                .filter((item) => item.children?.some((child) => child.active))
                .map((item) => item.title),
        );

        if (titles.length === 0) {
            return;
        }

        setOpenMenus((current) => {
            const added = titles.filter((title) => !current.includes(title));

            return added.length === 0 ? current : [...current, ...added];
        });
    }, [page.url]);

    useEffect(() => {
        if (!activeGroup) {
            return;
        }

        setOpenGroups((current) => {
            if (current.length === 1 && current[0] === activeGroup.label) {
                return current;
            }

            writeSavedOpenGroups([activeGroup.label]);

            return [activeGroup.label];
        });
    }, [page.url]);

    useEffect(() => {
        const frame = window.requestAnimationFrame(() => {
            const container = navRef.current;
            const node = container?.querySelector<HTMLElement>('[aria-current="page"]');

            if (!node || !container) {
                return;
            }

            const nodeRect = node.getBoundingClientRect();
            const containerRect = container.getBoundingClientRect();
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const nextTop = nodeRect.top - containerRect.top + container.scrollTop - 8;

            if (nodeRect.top < containerRect.top + 4 || nodeRect.bottom > containerRect.bottom - 4) {
                container.scrollTo({
                    top: Math.max(nextTop, 0),
                    behavior: reduceMotion ? 'auto' : 'smooth',
                });
            }
        });

        return () => window.cancelAnimationFrame(frame);
    }, [page.url, collapsed]);

    useEffect(() => {
        if (collapsed || openGroups.length === 0) {
            return;
        }

        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const timer = window.setTimeout(() => {
            const container = navRef.current;
            const label = openGroups[openGroups.length - 1];
            const group = label
                ? container?.querySelector<HTMLElement>(`[data-sidebar-group="${CSS.escape(label)}"]`)
                : null;
            const items = group?.querySelector<HTMLElement>('[data-sidebar-group-items]');
            const target = items ?? group;

            if (!container || !target) {
                return;
            }

            const targetRect = target.getBoundingClientRect();
            const containerRect = container.getBoundingClientRect();
            const hiddenBelow = targetRect.bottom > containerRect.bottom - 8;
            const hiddenAbove = targetRect.top < containerRect.top + 8;

            if (!hiddenBelow && !hiddenAbove) {
                return;
            }

            const nextTop = hiddenBelow
                ? container.scrollTop + (targetRect.bottom - containerRect.bottom) + 12
                : container.scrollTop - (containerRect.top - targetRect.top) - 12;

            container.scrollTo({
                top: Math.max(nextTop, 0),
                behavior: reduceMotion ? 'auto' : 'smooth',
            });
        }, reduceMotion ? 0 : 520);

        return () => window.clearTimeout(timer);
    }, [collapsed, openGroups]);

    const displayLevel = page.props.auth.accessContext?.levelName ?? user.level?.name ?? 'Standard Access';

    return (
        <aside
            data-app-sidebar
            className={cn(
                'flex h-full w-full flex-col overflow-hidden rounded-2xl border border-[#cfe0d6] bg-[linear-gradient(180deg,#f4faf6_0%,#d7e8df_100%)] shadow-sm transition-[padding] duration-500 ease-in-out motion-reduce:transition-none dark:border-white/10 dark:bg-[linear-gradient(180deg,#1b342b_0%,#102019_100%)]',
                collapsed ? 'p-2' : 'p-4 sm:p-5',
                className,
            )}
        >
            <div className="flex min-h-0 flex-1 flex-col gap-5">
                <div className="flex shrink-0 flex-col gap-2">
                    {onToggleCollapse ? (
                        <div className={cn('flex', collapsed ? 'justify-center' : 'justify-end')}>
                            <button
                                type="button"
                                onClick={onToggleCollapse}
                                title={collapsed ? 'Show sidebar' : 'Hide sidebar'}
                                aria-label={collapsed ? 'Show sidebar' : 'Hide sidebar'}
                                aria-expanded={!collapsed}
                                className="inline-flex size-9 items-center justify-center rounded-md border border-primary/40 bg-primary/10 text-primary shadow-sm transition hover:bg-primary/20 hover:text-primary focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 focus:ring-offset-background"
                            >
                                {collapsed ? (
                                    <PanelLeftOpenIcon className="size-4" />
                                ) : (
                                    <PanelLeftCloseIcon className="size-4" />
                                )}
                            </button>
                        </div>
                    ) : null}

                    {/* Brand / Logo Header */}
                    <div className="flex items-center border-b border-[#cfe0d6] pb-4 dark:border-white/10">
                        <Link
                            href={
                                canViewDashboard
                                    ? route('dashboard')
                                    : canViewClientPortal
                                      ? route('portal.index')
                                      : route('profile.edit')
                            }
                            onClick={onNavigate}
                            className="flex min-w-0 items-center gap-2.5 transition hover:opacity-90"
                            title={collapsed ? 'Gateway Workspace' : undefined}
                        >
                            <ApplicationLogo
                                className={cn(
                                    'shrink-0 bg-background transition-[width,height] duration-500 ease-in-out motion-reduce:transition-none',
                                    collapsed ? 'size-12' : 'size-16',
                                )}
                            />
                            <span
                                className={cn(
                                    'flex min-w-0 flex-col overflow-hidden whitespace-nowrap transition-[max-width,opacity] duration-500 ease-in-out motion-reduce:transition-none',
                                    collapsed ? 'max-w-0 opacity-0' : 'max-w-[9rem] opacity-100',
                                )}
                            >
                                <span className="text-base font-bold tracking-tight text-foreground">
                                    Gateway
                                </span>
                                <span className="text-[11px] font-medium uppercase tracking-wider text-muted-foreground">
                                    Workspace
                                </span>
                            </span>
                        </Link>
                    </div>
                </div>

                {/* Logged User Info Card */}
                <div
                    title={collapsed ? user.name : undefined}
                    className={cn(
                        'shrink-0 overflow-hidden rounded-xl border transition-all duration-500 ease-in-out motion-reduce:transition-none',
                        collapsed
                            ? 'border-transparent bg-transparent p-0'
                            : 'dash-soft dash-border bg-white/75 p-3.5 dark:bg-black/20',
                    )}
                >
                    <div className={cn('flex items-center', collapsed ? 'justify-center' : 'items-start gap-3')}>
                        <UserAvatar
                            name={user.name}
                            avatarUrl={user.avatar_url}
                            initials={user.initials}
                            className="size-10 shrink-0 ring-2 dash-ring"
                        />
                        <div
                            className={cn(
                                'grid min-w-0 transition-[grid-template-columns,opacity] duration-500 ease-in-out motion-reduce:transition-none',
                                collapsed ? 'grid-cols-[0fr] opacity-0' : 'flex-1 grid-cols-[1fr] opacity-100',
                            )}
                        >
                            <div className="overflow-hidden">
                                <p className="truncate text-sm font-semibold text-foreground">
                                    {user.name}
                                </p>
                                <p className="truncate text-xs text-muted-foreground">
                                    {user.email}
                                </p>
                                <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <Badge
                                        variant="outline"
                                        className="dash-soft dash-border dash-text border text-[10px]"
                                    >
                                        <ShieldCheckIcon className="dash-icon mr-1 size-3" />
                                        {displayLevel}
                                    </Badge>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div
                        className={cn(
                            'grid transition-[grid-template-rows,opacity,margin] duration-500 ease-in-out motion-reduce:transition-none',
                            collapsed ? 'mt-0 grid-rows-[0fr] opacity-0' : 'mt-3 grid-rows-[1fr] opacity-100',
                        )}
                    >
                        <div className="overflow-hidden">
                            <div className="dash-soft dash-border flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs text-foreground">
                                <ClockIcon className="dash-icon size-3.5 shrink-0" />
                                <div className="min-w-0 flex-1 leading-snug">
                                    <span className="font-medium text-foreground">
                                        Last login:
                                    </span>{' '}
                                    <span className="dash-text font-semibold">
                                        {formatLastLogin(user.last_login_at)}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Navigation Sections */}
                <nav ref={navRef} className="flex min-h-0 flex-1 flex-col overflow-y-auto">
                    {!collapsed && navigationGroups.some((group) => !group.plain) && (
                        <div className="mb-2 flex justify-end">
                            <button
                                type="button"
                                onClick={toggleAllGroups}
                                aria-label={allGroupsOpen ? 'Close all menus' : 'Open all menus'}
                                title={allGroupsOpen ? 'Close all menus' : 'Open all menus'}
                                className="inline-flex size-8 items-center justify-center rounded-lg text-muted-foreground transition hover:bg-white/70 hover:text-foreground dark:hover:bg-white/10"
                            >
                                {allGroupsOpen ? (
                                    <ChevronsDownUpIcon className="size-4" />
                                ) : (
                                    <ChevronsUpDownIcon className="size-4" />
                                )}
                            </button>
                        </div>
                    )}
                    <div className="flex flex-col gap-5">
                    {navigationGroups.map((group, index) => {
                        const GroupIcon = group.icon;
                        const open = group.plain || collapsed || openGroups.includes(group.label);
                        const hasNewMail = group.items.some((item) => item.mailPreview) && unreadMail > 0;

                        return (
                        <div
                            key={group.label}
                            data-sidebar-group={group.label}
                            className={cn(
                                'flex flex-col transition-[gap,padding,border-color] duration-500 ease-in-out motion-reduce:transition-none',
                                collapsed ? 'gap-1' : 'gap-1.5',
                                index > 0 && collapsed && 'border-t border-border pt-3',
                            )}
                        >
                            {!group.plain && (
                            <button
                                type="button"
                                data-sidebar-group-open={open ? 'true' : undefined}
                                aria-expanded={open}
                                onClick={() => toggleGroup(group.label)}
                                className={cn(
                                    'flex w-full items-center gap-2 overflow-hidden rounded-lg px-1 text-left text-[11px] font-semibold uppercase tracking-wider text-muted-foreground/80 transition-all duration-500 ease-in-out hover:bg-white/70 hover:text-foreground motion-reduce:transition-none dark:hover:bg-white/10',
                                    collapsed ? 'hidden' : 'max-h-11 min-h-11 py-2 opacity-100',
                                )}
                            >
                                <GroupIcon
                                    className={cn(
                                        'size-6 shrink-0',
                                        hasNewMail
                                            ? 'animate-mail-alert text-red-600 dark:text-red-400'
                                            : 'text-emerald-700 dark:text-emerald-300',
                                    )}
                                />
                                <span className="min-w-0 flex-1 truncate">{group.label}</span>
                                <ChevronDownIcon
                                    className={cn(
                                        'size-4 shrink-0 transition-transform duration-500 ease-in-out motion-reduce:transition-none',
                                        open ? 'rotate-0' : '-rotate-90',
                                    )}
                                />
                            </button>
                            )}
                            <div
                                className={cn(
                                    'grid transition-[grid-template-rows,opacity] duration-500 ease-in-out motion-reduce:transition-none',
                                    collapsed && 'transition-none',
                                    open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                                )}
                            >
                            <div
                                data-sidebar-group-items
                                aria-hidden={open ? undefined : true}
                                className={cn(
                                    'flex min-h-0 flex-col gap-1 overflow-hidden',
                                    !collapsed && !group.plain && 'pl-7',
                                    !open && 'pointer-events-none',
                                )}
                            >
                                {group.items.map((item) => {
                                    if (item.children?.length) {
                                        if (collapsed) {
                                            return item.children.map((child) => (
                                                <SidebarNavLink
                                                    key={child.title}
                                                    item={child}
                                                    collapsed={collapsed}
                                                    unreadMail={unreadMail}
                                                    onNavigate={onNavigate}
                                                />
                                            ));
                                        }

                                        const nestedOpen = openMenus.includes(item.title);
                                        const Icon = item.icon;

                                        return (
                                            <div key={item.title} className="flex flex-col gap-1">
                                                <button
                                                    type="button"
                                                    aria-expanded={nestedOpen}
                                                    onClick={() => setOpenMenus((current) => (
                                                        current.includes(item.title)
                                                            ? current.filter((title) => title !== item.title)
                                                            : [...current, item.title]
                                                    ))}
                                                    className="flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-sm font-medium text-muted-foreground transition-colors hover:bg-white/70 hover:text-foreground dark:hover:bg-white/10"
                                                >
                                                    <span className="flex min-w-0 items-center gap-2.5">
                                                        <Icon className="size-4 shrink-0 text-emerald-700 dark:text-emerald-300" />
                                                        <span className="truncate">{item.title}</span>
                                                    </span>
                                                    <ChevronDownIcon
                                                        className={cn(
                                                            'size-4 shrink-0 transition-transform duration-500 ease-in-out motion-reduce:transition-none',
                                                            nestedOpen ? 'rotate-0' : '-rotate-90',
                                                        )}
                                                    />
                                                </button>
                                                <div
                                                    className={cn(
                                                        'grid transition-[grid-template-rows,opacity] duration-500 ease-in-out motion-reduce:transition-none',
                                                        nestedOpen ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                                                    )}
                                                >
                                                    <div className={cn(
                                                        'flex min-h-0 flex-col gap-1 overflow-hidden pl-4',
                                                        !nestedOpen && 'pointer-events-none',
                                                    )}>
                                                        {item.children.map((child) => (
                                                            <SidebarNavLink
                                                                key={child.title}
                                                                item={child}
                                                                collapsed={false}
                                                                unreadMail={unreadMail}
                                                                onNavigate={onNavigate}
                                                            />
                                                        ))}
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    }

                                    return (
                                        <SidebarNavLink
                                            key={item.title}
                                            item={item}
                                            collapsed={collapsed}
                                            unreadMail={unreadMail}
                                            onNavigate={onNavigate}
                                        />
                                    );
                                })}
                            </div>
                            </div>
                        </div>
                        );
                    })}
                    </div>
                </nav>
            </div>

            {/* Bottom Actions & User Account */}
            <div className="mt-4 flex shrink-0 flex-col gap-2 border-t border-[#cfe0d6] pt-4 dark:border-white/10 lg:hidden">
                {/* Log out (desktop uses the top navbar) */}
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setConfirmLogout(true)}
                    className="w-full justify-start px-2.5 text-xs text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-950/40"
                >
                    <LogOutIcon className="size-3.5 shrink-0" />
                    <span className="ml-2">Log out</span>
                </Button>
            </div>
            <LogoutConfirmDialog open={confirmLogout} onOpenChange={setConfirmLogout} />
        </aside>
    );
}
