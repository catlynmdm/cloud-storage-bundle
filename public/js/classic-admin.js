/*
 * Catlyn Cloud Storage – entry point in the classic admin (/admin).
 * Adds "Cloud Storage" under Settings and opens the setup screen in a tab.
 */
catlyn.registerNS("catlyn.cloudStorage.panel");

catlyn.cloudStorage.panel = Class.create({
    tabId: "catlyn_cloud_storage",

    initialize: function () {
        var tabPanel = Ext.getCmp("catlyn_panel_tabs");
        var existing = Ext.getCmp(this.tabId);
        if (existing) {
            tabPanel.setActiveItem(existing);
            return;
        }

        this.panel = new Ext.Panel({
            id: this.tabId,
            title: "Cloud Storage",
            iconCls: "catlyn_cloud_storage_nav_icon",
            border: false,
            layout: "fit",
            closable: true,
            html: '<iframe src="/admin/catlyn/cloud-storage?embed=1" title="Cloud Storage settings" ' +
                'style="width:100%;height:100%;border:0;display:block;background:#f6f7f9"></iframe>'
        });

        tabPanel.add(this.panel);
        tabPanel.setActiveItem(this.panel);
        this.panel.on("destroy", function () {
            catlyn.globalmanager.remove("catlyn_cloud_storage");
        });
        catlyn.layout.refresh();
    }
});

document.addEventListener(catlyn.events.preMenuBuild, function (e) {
    var user = catlyn.globalmanager.get("user");
    var menu = e.detail.menu;
    if (!user || !user.isAllowed("catlyn_cloud_storage") || !menu.settings) {
        return;
    }

    menu.settings.items.push({
        text: "Cloud Storage",
        iconCls: "catlyn_cloud_storage_nav_icon",
        itemId: "catlyn_menu_settings_cloud_storage",
        handler: function () {
            var open = catlyn.globalmanager.get("catlyn_cloud_storage");
            if (open) {
                open.initialize();
            } else {
                catlyn.globalmanager.add("catlyn_cloud_storage", new catlyn.cloudStorage.panel());
            }
        }
    });
});
