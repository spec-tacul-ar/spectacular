import alerts from './modules/alerts';
import auth from './modules/auth';
import Actor from './models/Actor';
import Assignment from './models/Assignment';
import Collaboration from './models/Collaboration';
import Comment from './models/Comment';
import Criterion from './models/Criterion';
import Feature from './models/Feature';
import Invitation from './models/Invitation';
import modal from './modules/modal';
import Model from './Model';
import piniaPluginPersistedstate from 'pinia-plugin-persistedstate';
import Project from './models/Project';
import Requirement from './models/Requirement';
import Repository from './Repository';
import Token from './models/Token';
import Unknown from './models/Unknown';
import { createPinia, defineStore } from 'pinia';

const pinia = createPinia();
pinia.use(piniaPluginPersistedstate);

export const useAlertsStore = defineStore('alerts', alerts);
export const useAuthStore = defineStore('auth', auth);
export const useModalStore = defineStore('modal', modal);

Model.repositories = {
    actors: defineStore('actors', Repository(Actor)),
    assignments: defineStore('assignments', Repository(Assignment)),
    collaborations: defineStore('collaborations', Repository(Collaboration)),
    comments: defineStore('comments', Repository(Comment)),
    criteria: defineStore('criteria', Repository(Criterion)),
    features: defineStore('features', Repository(Feature)),
    invitations: defineStore('invitations', Repository(Invitation)),
    projects: defineStore('projects', Repository(Project)),
    requirements: defineStore('requirements', Repository(Requirement)),
    tokens: defineStore('tokens', Repository(Token)),
    unknowns: defineStore('unknowns', Repository(Unknown)),
};

export default pinia;
