import Filters from '../Filters';
import Model from '../Model';
import { useAuthStore } from '@/stores';

export default class Project extends Model {
    static repository_name = 'projects';

    constructor(data) {
        super(data);

        this.filters = new Filters(this.id);
    }

    onDelete() {
        for (const relation of ['features', 'actors', 'participants', 'invitations']) {
            this.constructor.repository(relation).deleteMany(this[relation].pluck('id').all());
        }
    }

    get participants() {
        return this.constructor.repository('participants').collection.where('project_id', this.id);
    }
    set participants(participants) {
        this.constructor.repository('participants').saveMany(participants);
    }

    get features() {
        return this.constructor.repository('features').collection.where('project_id', this.id);
    }
    set features(features) {
        this.constructor.repository('features').saveMany(features);
    }

    get invitations() {
        return this.constructor.repository('invitations').collection.where('project_id', this.id);
    }
    set invitations(invitations) {
        this.constructor.repository('invitations').saveMany(invitations);
    }

    get has_new_changes() {
        if (!this.activity_at || !this.read_at) {
            return false;
        }

        return Date.parse(this.activity_at) > Date.parse(this.read_at);
    }

    get is_public() {
        return !!this.slug;
    }

    get my_participant() {
        const account = useAuthStore().account;

        return this.participants.firstWhere('account_id', account.id);
    }

    get my_role() {
        return this.my_participant?.role;
    }

    get my_role_name() {
        return this.my_participant?.role_name ?? null;
    }

    get needs_refresh() {
        return !this.is_hydrated
            || !this.can_collaborate
            || !this.activity_at
            || !this.read_at
            || this.has_new_changes;
    }

    get can_collaborate() {
        return ['owner', 'editor', 'viewer'].includes(this.my_role);
    }

    get can_follow() {
        return this.is_public && !this.archived_at && !this.my_role;
    }

    get can_manage() {
        return this.my_role === 'owner' && !this.archived_at;
    }

    get can_restore() {
        return this.my_role === 'owner' && this.archived_at;
    }

    get can_write() {
        return ['editor', 'owner'].includes(this.my_role) && !this.archived_at;
    }

    get actors() {
        return this.constructor.repository('actors').collection.where('project_id', this.id);
    }
    set actors(actors) {
        this.constructor.repository('actors').saveMany(actors);
    }
}
