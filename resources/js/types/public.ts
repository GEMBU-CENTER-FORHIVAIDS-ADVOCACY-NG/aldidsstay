export type PublicHotel = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    logoUrl: string | null;
    coverUrl: string | null;
    address: string | null;
    city: string | null;
    state: string | null;
    country: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    starRating: number | null;
    currency: string;
    primaryColor: string | null;
    timezone: string;
    checkInTime: string;
    checkOutTime: string;
    seoTitle: string;
    seoDescription: string | null;
};

export type HotelImage = {
    id: number;
    url: string;
    caption?: string | null;
};

export type RoomTypeData = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    basePrice: number;
    capacity: number;
    bedType: string | null;
    size: number | null;
    amenities: string[];
    images: { id: number; url: string }[];
    availableRooms: number;
};

export type RoomDetail = Omit<RoomTypeData, 'amenities'> & {
    amenities: { id: number; name: string; icon: string | null }[];
};

export type MenuItemData = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    price: number;
    imageUrl: string | null;
    isAvailable: boolean;
    isFeatured: boolean;
    dietaryTags: string[];
    preparationTime: number | null;
};

export type MenuCategoryData = {
    id: number;
    name: string;
    slug: string;
    items: MenuItemData[];
};

export type ReviewData = {
    id: number;
    rating: number;
    comment: string | null;
    author: string;
    subject: string;
};

export type HotelAmenity = {
    id: number;
    name: string;
    icon: string | null;
};

export type BookingData = {
    id: number;
    reference: string;
    status: string;
    statusLabel: string;
    checkIn: string;
    checkOut: string;
    nights: number;
    adults: number;
    children: number;
    roomNumber: string;
    roomType: string;
    guestName: string;
    subtotal: number;
    tax: number;
    serviceCharge: number;
    discount: number;
    promoCode?: string | null;
    total: number;
    outstanding: number;
    notes: string | null;
    createdAt: string | null;
};

export type PricingQuote = {
    nights: number;
    nightly_rate: number;
    subtotal: number;
    discount: number;
    tax: number;
    service_charge: number;
    total: number;
    deposit: number;
};
