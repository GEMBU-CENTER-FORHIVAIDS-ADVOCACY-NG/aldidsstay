export type Option = {
    value: number | string;
    label: string;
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
    isActive: boolean;
    roomsCount: number;
};

export type RoomData = {
    id: number;
    number: string;
    floor: string | null;
    status: string;
    notes: string | null;
    roomTypeId: number;
    roomType: string | null;
};

export type MenuCategoryData = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    sortOrder: number;
    isActive: boolean;
    itemsCount: number;
};

export type MenuItemData = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    price: number;
    imagePath: string | null;
    imageUrl: string | null;
    isAvailable: boolean;
    isFeatured: boolean;
    dietaryTags: string[];
    preparationTime: number | null;
    categoryId: number;
    category: string | null;
};
