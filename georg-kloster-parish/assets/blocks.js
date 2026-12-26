( function ( blocks, element, serverSideRender, i18n ) {
    'use strict';
    const names = {
        profile: i18n.__( 'Parish profile', 'georg-kloster-parish' ),
        contacts: i18n.__( 'Parish contacts', 'georg-kloster-parish' ),
        clergy: i18n.__( 'Clergy', 'georg-kloster-parish' ),
        places: i18n.__( 'Places', 'georg-kloster-parish' ),
    };
    Object.keys( names ).forEach( function ( key ) {
        const name = 'gkpc/' + key;
        blocks.registerBlockType( name, {
            apiVersion: 3,
            title: names[ key ],
            category: 'widgets',
            edit: function () { return element.createElement( serverSideRender, { block: name } ); },
            save: function () { return null; },
        } );
    } );
} )( wp.blocks, wp.element, wp.serverSideRender, wp.i18n );
