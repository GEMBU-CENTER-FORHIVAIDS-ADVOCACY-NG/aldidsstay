export const SUPPORTED_LOCALES = ['en', 'fr', 'es'] as const;

export type Locale = (typeof SUPPORTED_LOCALES)[number];

const dictionary: Record<Locale, Record<string, string>> = {
    en: {
        home: 'Home',
        rooms: 'Rooms',
        restaurant: 'Restaurant',
        menu: 'Menu',
        gallery: 'Gallery',
        about: 'About',
        contact: 'Contact',
        bookStay: 'Book a stay',
        dashboard: 'Dashboard',
        logout: 'Log out',
        myBookings: 'My bookings',
        myOrders: 'My orders',
        myReservations: 'My reservations',
        basket: 'Basket',
        language: 'Language',
    },
    fr: {
        home: 'Accueil',
        rooms: 'Chambres',
        restaurant: 'Restaurant',
        menu: 'Menu',
        gallery: 'Galerie',
        about: 'À propos',
        contact: 'Contact',
        bookStay: 'Réserver un séjour',
        dashboard: 'Tableau de bord',
        logout: 'Se déconnecter',
        myBookings: 'Mes réservations',
        myOrders: 'Mes commandes',
        myReservations: 'Mes réservations de table',
        basket: 'Panier',
        language: 'Langue',
    },
    es: {
        home: 'Inicio',
        rooms: 'Habitaciones',
        restaurant: 'Restaurante',
        menu: 'Menú',
        gallery: 'Galería',
        about: 'Acerca de',
        contact: 'Contacto',
        bookStay: 'Reservar una estancia',
        dashboard: 'Panel',
        logout: 'Cerrar sesión',
        myBookings: 'Mis reservas',
        myOrders: 'Mis pedidos',
        myReservations: 'Mis reservas de mesa',
        basket: 'Cesta',
        language: 'Idioma',
    },
};

export function t(locale: string | null | undefined, key: string): string {
    const code = (SUPPORTED_LOCALES as readonly string[]).includes(locale ?? '')
        ? (locale as Locale)
        : 'en';

    return dictionary[code][key] ?? dictionary.en[key] ?? key;
}
