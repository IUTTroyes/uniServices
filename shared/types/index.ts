export interface Category {
  id: string;
  name: string;
  parentId?: string;
  children?: Category[];
  documentCount: number;
  icon: string;
  color: string;
  packageKey?: string;
  isSystem?: boolean;
  departementId?: string;
}

export interface Document {
  id: string;
  visibility?: string;
  /** Calculé par le serveur pour la personne connectée. */
  modifiable?: boolean;
  partageInstance?: boolean;
  typesPersonnel?: string[];
  semestresIds?: number[];
  ciblage?: string[];
  title: string;
  type: DocumentType;
  size: number;
  lastModified: Date;
  description?: string;
  categoryId: string;
  isFavorite: boolean;
  author: string;
  version: string;
  tags: string[];
  departementId?: string;
  fichierDisponible?: boolean;
}

export type DocumentType = 'pdf' | 'excel' | 'word' | 'powerpoint' | 'image' | 'video' | 'audio' | 'text' | 'archive';

export type SortField = 'title' | 'lastModified' | 'size' | 'type';
export type SortOrder = 'asc' | 'desc';

export interface PaginationInfo {
  currentPage: number;
  totalPages: number;
  totalItems: number;
  itemsPerPage: number;
}

export type ViewMode = 'grid' | 'list';

// API Platform JSON-LD entities
export * from './entity/JsonLd';

export * from './survey';


