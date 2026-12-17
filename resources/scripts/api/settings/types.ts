export interface SiteSettings {
    name: string;
    /** Where the logo uploaded in the admin settings is served from, if there is one. */
    logo: string | null;
    locale: string;
    userAvatarsEnabled: boolean;
    fileManagerPaginated?: boolean;
    fileManagerPageSize?: number;
    recaptcha: {
        enabled: boolean;
        siteKey: string;
    };
}
