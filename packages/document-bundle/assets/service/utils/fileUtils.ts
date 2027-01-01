import type { DocumentType } from '@types';

export const getFileIcon = (type: DocumentType): string => {
  const icons: Record<DocumentType, string> = {
    pdf: 'pi pi-file-pdf',
    excel: 'pi pi-file-excel',
    word: 'pi pi-file-word',
    powerpoint: 'pi pi-desktop',
    image: 'pi pi-image',
    video: 'pi pi-video',
    audio: 'pi pi-volume-up',
    text: 'pi pi-file',
    archive: 'pi pi-box'
  };
  return icons[type] ?? 'pi pi-file';
};

export const getFileIconColor = (type: DocumentType): string => {
  const colors: Record<DocumentType, string> = {
    pdf: 'text-red-500',
    excel: 'text-green-500',
    word: 'text-blue-500',
    powerpoint: 'text-orange-500',
    image: 'text-purple-500',
    video: 'text-pink-500',
    audio: 'text-yellow-500',
    text: 'text-gray-500',
    archive: 'text-indigo-500'
  };
  return colors[type] ?? 'text-gray-500';
};

/** Fond de la tuile d'un fichier, dans la teinte de son type. */
export const getFileIconFond = (type: DocumentType): string => {
  const fonds: Record<DocumentType, string> = {
    pdf: 'bg-red-50 dark:bg-red-950',
    excel: 'bg-green-50 dark:bg-green-950',
    word: 'bg-blue-50 dark:bg-blue-950',
    powerpoint: 'bg-orange-50 dark:bg-orange-950',
    image: 'bg-purple-50 dark:bg-purple-950',
    video: 'bg-pink-50 dark:bg-pink-950',
    audio: 'bg-yellow-50 dark:bg-yellow-950',
    text: 'bg-gray-100 dark:bg-gray-800',
    archive: 'bg-indigo-50 dark:bg-indigo-950'
  };
  return fonds[type] ?? 'bg-gray-100 dark:bg-gray-800';
};

export const formatFileSize = (bytes: number): string => {
  if (bytes === 0) return '0 B';
  
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  
  return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
};

export const formatDate = (date: Date): string => {
  return new Intl.DateTimeFormat('fr-FR', {
    year: 'numeric',
    month: 'short',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit'
  }).format(date);
};

export const getFileExtension = (type: DocumentType): string => {
  const extensions: Record<DocumentType, string> = {
    pdf: 'PDF',
    excel: 'XLSX',
    word: 'DOCX',
    powerpoint: 'PPTX',
    image: 'IMG',
    video: 'MP4',
    audio: 'MP3',
    text: 'TXT',
    archive: 'ZIP'
  };
  return extensions[type] ?? 'FICHIER';
};
