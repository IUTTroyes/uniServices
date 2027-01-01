import { defineStore } from 'pinia';
import {
  getInboxService,
  getUnreadCountService,
  getMessageService,
  getSentMessagesService,
  sendMessageService,
  toggleReadMessageService,
  markAllMessagesAsReadService,
  toggleArchiveMessageService,
} from '../service/messageService';

export const PAR_PAGE = 20;

export const useMessageStore = defineStore('message', {
  state: () => ({
    messages: [],
    sentMessages: [],
    total: 0,
    first: 0,
    totalSent: 0,
    firstSent: 0,
    currentMessage: null,
    unreadCount: 0,
    isLoading: false,
    activeFilter: 'all', // 'all', 'unread', 'archived'
    searchQuery: '',
    error: null,
  }),

  getters: {
    hasUnread: (state) => state.unreadCount > 0,
  },

  actions: {
    async fetchUnreadCount() {
      try {
        const response = await getUnreadCountService();
        this.unreadCount = response?.unreadCount ?? 0;
        return this.unreadCount;
      } catch (err) {
        console.error('Erreur lors de la récupération des messages non lus:', err);
        return 0;
      }
    },

    async fetchInbox(params = {}) {
      this.isLoading = true;
      this.error = null;
      try {
        const mergedParams = {
          status: this.activeFilter,
          search: this.searchQuery,
          limit: PAR_PAGE,
          offset: this.first,
          ...params,
        };
        const response = await getInboxService(mergedParams);
        this.messages = response?.messages ?? [];
        this.total = response?.total ?? this.messages.length;
        this.unreadCount = response?.unreadCount ?? this.unreadCount;
        // La page demandée n'existe plus (dernier message archivé) : on revient sur la précédente.
        if (this.messages.length === 0 && this.total > 0 && this.first > 0) {
          this.first = Math.max(0, this.first - PAR_PAGE);
          await this.fetchInbox(params);
        }
      } catch (err) {
        this.error = err.response?.data?.message || 'Erreur lors du chargement des messages';
        console.error(err);
      } finally {
        this.isLoading = false;
      }
    },

    async fetchMessage(id) {
      this.isLoading = true;
      this.error = null;
      try {
        const response = await getMessageService(id);
        this.currentMessage = response;
        // Le serveur a pu marquer le message comme lu : son décompte fait foi.
        if (typeof response?.unreadCount === 'number') {
          this.unreadCount = response.unreadCount;
        }
        return response;
      } catch (err) {
        this.error = err.response?.data?.message || 'Erreur lors de la lecture du message';
        throw err;
      } finally {
        this.isLoading = false;
      }
    },

    async toggleRead(id, isLu) {
      try {
        const response = await toggleReadMessageService(id, isLu);
        if (response?.success) {
          const item = this.messages.find(m => m.id === id);
          if (item) {
            item.isLu = response.isLu;
          }
          if (this.currentMessage && this.currentMessage.id === id) {
            this.currentMessage.isLu = response.isLu;
          }
          if (typeof response.unreadCount === 'number') {
            this.unreadCount = response.unreadCount;
          }
        }
        return response;
      } catch (err) {
        console.error('Erreur toggle read:', err);
      }
    },

    async markAllAsRead() {
      try {
        const response = await markAllMessagesAsReadService();
        if (response?.success) {
          this.messages.forEach(m => {
            m.isLu = true;
          });
          this.unreadCount = 0;
        }
        return response;
      } catch (err) {
        console.error('Erreur mark all as read:', err);
        throw err;
      }
    },

    async toggleArchive(id, isArchive) {
      try {
        const response = await toggleArchiveMessageService(id, isArchive);
        if (response?.success) {
          const item = this.messages.find(m => m.id === id);
          if (item) {
            item.isArchive = response.isArchive;
          }
          // Si on est dans la vue boîte de réception normale, on retire le message archivé
          if (this.activeFilter !== 'archived' && response.isArchive) {
            this.messages = this.messages.filter(m => m.id !== id);
          }
        }
        return response;
      } catch (err) {
        console.error('Erreur toggle archive:', err);
      }
    },

    async fetchSentMessages() {
      this.isLoading = true;
      this.error = null;
      try {
        const response = await getSentMessagesService({ limit: PAR_PAGE, offset: this.firstSent });
        this.sentMessages = response?.messages ?? [];
        this.totalSent = response?.total ?? this.sentMessages.length;
      } catch (err) {
        this.error = err.response?.data?.message || 'Erreur lors du chargement des messages envoyés';
        console.error('Erreur fetch sent messages:', err);
      } finally {
        this.isLoading = false;
      }
    },

    async sendMessage(payload) {
      this.isLoading = true;
      try {
        const response = await sendMessageService(payload);
        return response;
      } catch (err) {
        this.error = err.response?.data?.message || "Erreur lors de l'envoi du message";
        throw err;
      } finally {
        this.isLoading = false;
      }
    },
  },
});

