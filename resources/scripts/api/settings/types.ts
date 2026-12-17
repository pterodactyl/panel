export interface SiteSettings {
    name: string;
    /** Where the logo uploaded in the admin settings is served from, if there is one. */
    logo: string | null;
    locale: string;
    /** Timezone used by the panel to evaluate cron schedules. */
    timezone?: string;
    userAvatarsEnabled: boolean;
    recaptcha: {
        enabled: boolean;
        siteKey: string;
    };
}
